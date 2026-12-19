<?php

namespace App\Services\Learning;

use App\Models\Article;
use App\Models\ArticleCompletion;
use App\Models\LearningRoadmap;
use App\Models\RoadmapItem;
use App\Models\User;
use App\Policies\RoadmapPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoadmapService
{
    public function __construct(private readonly RoadmapPolicy $policy, private readonly ArticleCompletionService $completions) {}

    /**
     * @param  array{q?: ?string, level?: ?string, sort?: string}  $filters
     */
    public function list(User $user, bool $mine = false, ?string $origin = null, array $filters = []): mixed
    {
        $query = LearningRoadmap::query()->with('items');
        if ($mine || ! $this->policy->isAdmin($user)) {
            $query->where('user_id', $user->id);
        }

        if ($origin !== null) {
            $query->where('origin', $origin);
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
            $query->where(fn ($inner) => $inner->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(goal) LIKE ?', [$like]));
        }

        if (($filters['level'] ?? null) !== null) {
            $query->where('level', $filters['level']);
        }

        match ($filters['sort'] ?? 'created') {
            'title' => $query->orderBy('title')->orderBy('id'),
            'updated' => $query->orderByDesc('updated_at')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $this->refreshCourseLinks($query->get());
    }

    public function find(User $user, string $roadmapId): LearningRoadmap
    {
        $query = LearningRoadmap::query()->with('items')->whereKey($roadmapId);
        if (! $this->policy->isAdmin($user)) {
            $query->where('user_id', $user->id);
        }

        return $this->refreshCourseLinks(collect([$query->firstOrFail()]))->first();
    }

    /** Saved evidence is historical; only expose a course link while it is still public. */
    private function refreshCourseLinks(mixed $roadmaps): mixed
    {
        $ids = $roadmaps->flatMap(static fn (LearningRoadmap $roadmap) => $roadmap->origin === 'ai'
            ? $roadmap->items->pluck('article_id') : collect())
            ->filter()->unique()->values()->all();
        if ($ids === []) {
            return $roadmaps;
        }
        $published = Article::query()->published()->whereIn('id', $ids)
            ->with('publishedVersion:id,article_id,title')->get()->keyBy('id');
        $ownerIds = $roadmaps->pluck('user_id')->unique()->values()->all();
        $completed = ArticleCompletion::query()->whereIn('user_id', $ownerIds)->whereIn('article_id', $ids)
            ->get(['user_id', 'article_id'])->mapWithKeys(static fn (ArticleCompletion $row): array => [
                $row->user_id.'|'.$row->article_id => true,
            ]);
        foreach ($roadmaps as $roadmap) {
            if ($roadmap->origin !== 'ai') {
                continue;
            }
            foreach ($roadmap->items as $item) {
                if ($item->article_id === null) {
                    continue;
                }
                $details = $item->ai_details ?? [];
                $article = $published->get($item->article_id);
                $details['course'] = $article === null ? null : [
                    'id' => $article->id,
                    'title' => (string) $article->publishedVersion?->title,
                    'url' => '/courses/'.rawurlencode((string) $article->slug),
                    'reason' => $details['course']['reason'] ?? null,
                    'completed' => $completed->has($roadmap->user_id.'|'.$article->id),
                ];
                $item->ai_details = $details;
            }
        }

        return $roadmaps;
    }

    public function create(User $user, array $attributes): LearningRoadmap
    {
        return DB::transaction(fn (): LearningRoadmap => LearningRoadmap::query()->create([
            ...$attributes,
            'user_id' => $user->id,
        ]));
    }

    public function update(LearningRoadmap $roadmap, array $attributes): LearningRoadmap
    {
        return DB::transaction(function () use ($roadmap, $attributes): LearningRoadmap {
            $roadmap->update($attributes);

            return $this->refreshCourseLinks(collect([$roadmap->fresh(['items'])]))->first();
        });
    }

    public function delete(LearningRoadmap $roadmap): void
    {
        DB::transaction(fn () => $roadmap->delete());
    }

    public function createItem(LearningRoadmap $roadmap, array $attributes): RoadmapItem
    {
        try {
            return DB::transaction(function () use ($roadmap, $attributes): RoadmapItem {
                User::query()->whereKey($roadmap->user_id)->lockForUpdate()->firstOrFail();
                $item = $roadmap->items()->create($attributes);
                $this->completions->syncItem($item);

                return $item->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'position' => 'The position has already been taken.',
            ]);
        }
    }

    public function findItem(LearningRoadmap $roadmap, string $itemId): RoadmapItem
    {
        return $roadmap->items()->whereKey($itemId)->firstOrFail();
    }

    public function updateItem(RoadmapItem $item, array $attributes): RoadmapItem
    {
        try {
            return DB::transaction(function () use ($item, $attributes): RoadmapItem {
                User::query()->whereKey($item->roadmap()->value('user_id'))->lockForUpdate()->firstOrFail();
                $previousArticleId = $item->article_id;
                $item->update($attributes);
                if (array_key_exists('article_id', $attributes)) {
                    $this->completions->syncChangedItem($item, $previousArticleId);
                }

                return $item->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'position' => 'The position has already been taken.',
            ]);
        }
    }

    public function deleteItem(RoadmapItem $item): void
    {
        DB::transaction(fn () => $item->delete());
    }
}
