<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\ListArticleCompletionsRequest;
use App\Models\Article;
use App\Services\Learning\ArticleCompletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** ACT-BE-02: mark a course as completed for the caller only. */
class ArticleCompletionController extends Controller
{
    public function __construct(private readonly ArticleCompletionService $completions) {}

    public function index(ListArticleCompletionsRequest $request): JsonResponse
    {
        $ids = $request->validated('article_ids');

        return response()->json([
            'status' => 'success',
            'message' => 'Course completions retrieved successfully.',
            'data' => $this->completions->list($request->user(), $ids === null ? null : array_values($ids)),
        ]);
    }

    public function store(Request $request, string $article): JsonResponse
    {
        $completion = $this->completions->complete($request->user(), $this->publishedArticle($article));

        return response()->json([
            'status' => 'success',
            'message' => 'Course marked as completed.',
            'data' => [
                'article_id' => $completion->article_id,
                'completed_at' => $completion->completed_at?->toIso8601String(),
            ],
        ]);
    }

    public function destroy(Request $request, string $article): Response
    {
        // Unmarking never needs the article to still be published.
        $model = Article::query()->find($article);
        if ($model !== null) {
            $this->completions->uncomplete($request->user(), $model);
        }

        return response()->noContent();
    }

    private function publishedArticle(string $id): Article
    {
        return Article::query()->published()->findOrFail($id);
    }
}
