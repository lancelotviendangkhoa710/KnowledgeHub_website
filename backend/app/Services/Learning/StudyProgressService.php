<?php
namespace App\Services\Learning;
use App\Models\Article;
use App\Models\ArticleCompletion;
use App\Models\ArticleEnrollment;
use App\Models\User;
use App\Models\RoadmapItem;
use Illuminate\Support\Facades\DB;
class StudyProgressService
{
    public function start(User $user, Article $article): ArticleEnrollment
    {
        return DB::transaction(function () use ($user, $article): ArticleEnrollment {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            return ArticleEnrollment::query()->firstOrCreate(
                ['user_id' => $user->id, 'article_id' => $article->id], ['started_at' => now()],
            );
        });
    }
    public function list(User $user): array
    {
        $starts = ArticleEnrollment::query()->where('user_id', $user->id)->get()->keyBy('article_id');
        $completions = ArticleCompletion::query()->where('user_id', $user->id)->get()->keyBy('article_id');
        $ids = $starts->keys()->merge($completions->keys())->unique()->values();
        $articles = Article::query()->published()->whereIn('id', $ids)
            ->with(['publishedVersion', 'category'])->get()->keyBy('id');
        $courses = $ids->map(function (string $id) use ($starts, $completions, $articles): array {
            $article = $articles->get($id);
            return [
                'article_id' => $id,
                'title' => $article?->publishedVersion?->title ?? 'Khóa học không còn khả dụng',
                'url' => $article ? '/courses/'.$id : null,
                'category' => $article?->category?->name,
                'started_at' => $starts->get($id)?->started_at?->toIso8601String(),
                'completed_at' => $completions->get($id)?->completed_at?->toIso8601String(),
                'status' => $completions->has($id) ? 'completed' : 'in_progress',
            ];
        })->sortByDesc(fn (array $row) => $row['completed_at'] ?? $row['started_at'])->values();
        $roadmapArticleIds = RoadmapItem::query()->whereNotNull('article_id')
            ->whereHas('roadmap', fn ($query) => $query->where('user_id', $user->id)
                ->whereIn('status', ['active', 'paused']))->pluck('article_id');
        $roadmapCategories = Article::query()->published()->whereIn('id', $roadmapArticleIds)->pluck('category_id');
        $categories = $articles->pluck('category_id')->merge($roadmapCategories)->filter()->unique();
        $excludedIds = $ids->merge($roadmapArticleIds)->unique();
        $recommendations = $categories->isEmpty() ? collect() : Article::query()->published()
            ->whereIn('category_id', $categories)->whereNotIn('id', $excludedIds)
            ->with(['publishedVersion', 'category'])->orderByDesc('published_at')->orderBy('id')->limit(4)->get()
            ->map(fn (Article $article): array => [
                'article_id' => $article->id, 'title' => $article->publishedVersion?->title ?? 'Khóa học',
                'url' => '/courses/'.$article->id, 'category' => $article->category?->name,
            ]);
        return ['courses' => $courses, 'recommendations' => $recommendations];
    }
}
