<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Services\Learning\CourseVideoService;

class CourseVideoController extends Controller
{
    public function draft(Request $request, Article $article): JsonResponse
    {
        Gate::authorize('update', $article);
        return $this->listing($request, $article);
    }

    public function update(Request $request, Article $article, CourseVideoService $videos): JsonResponse
    {
        Gate::authorize('update', $article);
        $data = $request->validate([
            'videos' => ['present', 'array', 'list', 'max:5000'],
            'videos.*.video_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{11}$/D'],
            'videos.*.title' => ['required', 'string', 'max:200'],
        ]);
        $videos->replace($article, $data['videos']);

        return response()->json(['status' => 'success']);
    }

    public function __invoke(Request $request, Article $article): JsonResponse
    {
        abort_unless($article->isPublished(), 404);
        return $this->listing($request, $article);
    }

    private function listing(Request $request, Article $article): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1']])['page'] ?? 1);
        $query = DB::table('course_video_items')->where('article_id', $article->id);
        return response()->json(['status' => 'success', 'data' => [
            'total' => (clone $query)->count(),
            'videos' => $query->orderBy('position')->forPage($page, 50)
                ->get(['position', 'video_id', 'title']),
        ]]);
    }
}
