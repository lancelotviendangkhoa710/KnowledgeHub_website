<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Services\Learning\CourseQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class CourseQuizController extends Controller
{
    public function __construct(private readonly CourseQuizService $quizzes) {}

    public function show(Request $request, Article $article): JsonResponse
    {
        abort_unless($article->isPublished(), 404);
        $user = $request->user() ?? Auth::guard('sanctum')->user();
        return response()->json(['status' => 'success', 'data' => $this->quizzes->published($article, $user)]);
    }

    public function draft(Request $request, Article $article): JsonResponse
    {
        Gate::authorize('update', $article);
        return response()->json(['status' => 'success', 'data' => $this->quizzes->latest($article)]);
    }

    public function save(Request $request, Article $article): JsonResponse
    {
        Gate::authorize('update', $article);
        $questions = $request->input('questions');
        return response()->json(['status' => 'success', 'data' => $this->quizzes->save($article, $request->user(), is_array($questions) ? $questions : [])], 201);
    }

    public function publish(Request $request, Article $article): JsonResponse
    {
        Gate::authorize('publish', $article);
        abort_unless($article->isPublished(), 422);
        return response()->json(['status' => 'success', 'data' => $this->quizzes->publish($article)]);
    }

    public function submit(Request $request, Article $article): JsonResponse
    {
        abort_unless($article->isPublished(), 404);
        $data = $request->validate(['answers' => ['required', 'array', 'min:5', 'max:10'],
            'answers.*' => ['required', 'uuid']]);
        return response()->json(['status' => 'success', 'data' => $this->quizzes->submit($article, $request->user(), $data['answers'])], 201);
    }
}
