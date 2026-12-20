<?php
namespace App\Http\Controllers\Learning;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\LearningRoadmap;
use App\Services\Learning\StudyProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class StudyProgressController extends Controller
{
    public function __construct(private readonly StudyProgressService $progress) {}
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewOwnActivity', LearningRoadmap::class);
        return response()->json(['status' => 'success', 'data' => $this->progress->list($request->user())]);
    }
    public function start(Request $request, string $article): JsonResponse
    {
        $this->authorize('viewOwnActivity', LearningRoadmap::class);
        $entry = $this->progress->start($request->user(), Article::query()->published()->findOrFail($article));
        return response()->json(['status' => 'success', 'data' => [
            'article_id' => $entry->article_id,
            'started_at' => $entry->started_at->toIso8601String(),
        ]]);
    }
}
