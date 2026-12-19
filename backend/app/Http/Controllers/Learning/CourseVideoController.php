<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseVideoController extends Controller
{
    public function __invoke(Request $request, Article $article): JsonResponse
    {
        abort_unless($article->isPublished(), 404);
        $page = (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1']])['page'] ?? 1);
        $query = DB::table('course_video_items')->where('article_id', $article->id);
        return response()->json(['status' => 'success', 'data' => [
            'total' => (clone $query)->count(),
            'videos' => $query->orderBy('position')->forPage($page, 50)
                ->get(['position', 'video_id', 'title']),
        ]]);
    }
}
