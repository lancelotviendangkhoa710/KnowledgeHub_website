<?php

namespace App\Services\Learning;

use App\Models\Article;
use App\Models\ArticleCompletion;
use App\Models\RoadmapItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ACT-BE-01..03: the caller marks a course (published article) as completed or not.
 *
 * Marking also completes the caller's own roadmap steps that point to the same article; unmarking
 * moves those steps back to in_progress. Skipped steps are left alone. Both happen in one
 * transaction so the heatmap, history and roadmaps never disagree.
 */
class ArticleCompletionService
{
    public const MAX_IDS = 100;

    public function __construct(private readonly RoadmapProgressService $progress, private readonly CourseQuizService $quizzes) {}

    public function complete(User $user, Article $article): ArticleCompletion
    {
        return DB::transaction(function () use ($user, $article): ArticleCompletion {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $alreadyCompleted = ArticleCompletion::query()->where('user_id', $user->id)
                ->where('article_id', $article->id)->exists();
            abort_if(! $alreadyCompleted && $this->quizzes->hasPublishedQuiz($article)
                && ! $this->quizzes->hasPassed($user, $article), 409, 'Complete the course quiz with more than 70% correct answers first.');
            // Idempotent: a retry keeps the first completion time.
            $completion = ArticleCompletion::query()->firstOrCreate(
                ['user_id' => $user->id, 'article_id' => $article->id],
                ['completed_at' => now()],
            );

            foreach ($this->ownItems($user, $article) as $item) {
                if (! in_array($item->status, ['completed', 'skipped'], true)) {
                    $this->progress->update($item, 'completed', 'course');
                }
            }

            return $completion;
        });
    }

    public function uncomplete(User $user, Article $article): void
    {
        DB::transaction(function () use ($user, $article): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            ArticleCompletion::query()
                ->where('user_id', $user->id)
                ->where('article_id', $article->id)
                ->delete();

            foreach ($this->ownItems($user, $article) as $item) {
                if ($item->status === 'completed' && $item->progress?->status_source === 'course') {
                    $this->progress->update($item, 'in_progress');
                }
            }
        });
    }

    /**
     * The caller's completions, optionally limited to some articles.
     *
     * @param  list<string>|null  $articleIds
     * @return Collection<int, array{article_id: string, completed_at: string|null}>
     */
    public function list(User $user, ?array $articleIds): Collection
    {
        $query = ArticleCompletion::query()
            ->where('user_id', $user->id)
            ->orderByDesc('completed_at');

        if ($articleIds !== null) {
            $query->whereIn('article_id', $articleIds);
        }

        return $query->limit(500)->get()->map(fn (ArticleCompletion $row): array => [
            'article_id' => $row->article_id,
            'completed_at' => $row->completed_at?->toIso8601String(),
        ]);
    }

    public function syncItem(RoadmapItem $item): void
    {
        $item->refresh();
        if ($item->article_id === null || ! in_array($item->status, ['pending', 'in_progress'], true)) {
            return;
        }
        $ownerId = $item->roadmap()->value('user_id');
        if (ArticleCompletion::query()->where('user_id', $ownerId)->where('article_id', $item->article_id)->exists()) {
            $this->progress->update($item, 'completed', 'course');
        }
    }

    public function syncChangedItem(RoadmapItem $item, ?string $previousArticleId): void
    {
        if ($previousArticleId === $item->article_id) {
            return;
        }
        if ($item->status === 'completed' && $item->progress?->status_source === 'course') {
            $this->progress->update($item, 'in_progress');
            $item->refresh();
        }
        $this->syncItem($item);
    }

    /** @return Collection<int, RoadmapItem> */
    private function ownItems(User $user, Article $article): Collection
    {
        return RoadmapItem::query()
            ->select('roadmap_items.*')
            ->join('learning_roadmaps', 'learning_roadmaps.id', '=', 'roadmap_items.roadmap_id')
            ->where('learning_roadmaps.user_id', $user->id)
            ->where('roadmap_items.article_id', $article->id)
            ->with('progress')
            ->orderBy('roadmap_items.id')
            ->get();
    }
}
