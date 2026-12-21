<?php

use App\Http\Controllers\Learning\StudyProgressController;
use App\Http\Controllers\Learning\ActivityController;
use App\Http\Controllers\Learning\ArticleCompletionController;
use App\Http\Controllers\Learning\CourseQuizController;
use App\Http\Controllers\Learning\CourseVideoController;
use App\Http\Controllers\Learning\RoadmapItemController;
use App\Http\Controllers\Learning\RoadmapItemPrerequisiteController;
use App\Http\Controllers\Learning\RoadmapController;
use App\Http\Controllers\Learning\RoadmapProgressController;
use Illuminate\Support\Facades\Route;

// Domain: Learning / Owner: TEAM_MEMBER_C
Route::get('/v1/articles/{article}/quiz', [CourseQuizController::class, 'show'])->whereUuid('article');
Route::get('/v1/articles/{article}/videos', CourseVideoController::class)->whereUuid('article');
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/learning/study-progress', [StudyProgressController::class, 'index']);
    Route::put('/learning/articles/{article}/enrollment', [StudyProgressController::class, 'start'])
        ->whereUuid('article')->middleware('throttle:60,1,course-enrollment');
    Route::get('/v1/articles/{article}/videos/draft', [CourseVideoController::class, 'draft'])->whereUuid('article');
    Route::put('/v1/articles/{article}/videos', [CourseVideoController::class, 'update'])->whereUuid('article');
    Route::get('/v1/articles/{article}/quiz/draft', [CourseQuizController::class, 'draft'])->whereUuid('article');
    Route::post('/v1/articles/{article}/quiz', [CourseQuizController::class, 'save'])->whereUuid('article');
    Route::post('/v1/articles/{article}/quiz/publish', [CourseQuizController::class, 'publish'])->whereUuid('article');
    Route::post('/learning/articles/{article}/quiz/attempts', [CourseQuizController::class, 'submit'])
        ->whereUuid('article')->middleware('throttle:20,1,course-quiz-attempts');
    Route::get('/learning/roadmaps', [RoadmapController::class, 'index']);
    Route::post('/learning/roadmaps', [RoadmapController::class, 'store']);
    Route::get('/learning/roadmaps/{roadmap}', [RoadmapController::class, 'show'])->whereUuid('roadmap');
    Route::put('/learning/roadmaps/{roadmap}', [RoadmapController::class, 'update'])->whereUuid('roadmap');
    Route::delete('/learning/roadmaps/{roadmap}', [RoadmapController::class, 'destroy'])->whereUuid('roadmap');

    Route::post('/learning/roadmaps/{roadmap}/items', [RoadmapItemController::class, 'store'])->whereUuid('roadmap');
    Route::put('/learning/roadmaps/{roadmap}/items/{item}', [RoadmapItemController::class, 'update'])
        ->whereUuid('roadmap')
        ->whereUuid('item');
    Route::delete('/learning/roadmaps/{roadmap}/items/{item}', [RoadmapItemController::class, 'destroy'])
        ->whereUuid('roadmap')
        ->whereUuid('item');

    Route::get('/learning/roadmap-items/{item}/progress', [RoadmapProgressController::class, 'show'])->whereUuid('item');
    Route::patch('/learning/roadmap-items/{item}/progress', [RoadmapProgressController::class, 'update'])->whereUuid('item');

    // PRF-06, PRF-07: the caller's own activity for the profile heatmap and history.
    Route::get('/learning/activity', [ActivityController::class, 'daily']);
    Route::get('/learning/activity/recent', [ActivityController::class, 'recent']);

    // ACT-BE-02: the caller marks a course (published article) as completed.
    Route::get('/learning/completions', [ArticleCompletionController::class, 'index']);
    Route::put('/learning/articles/{article}/completion', [ArticleCompletionController::class, 'store'])
        ->whereUuid('article')
        ->middleware('throttle:60,1,article-completion');
    Route::delete('/learning/articles/{article}/completion', [ArticleCompletionController::class, 'destroy'])
        ->whereUuid('article')
        ->middleware('throttle:60,1,article-completion');

    Route::post('/learning/roadmap-items/{item}/prerequisites', [RoadmapItemPrerequisiteController::class, 'store'])
        ->whereUuid('item');
    Route::delete('/learning/roadmap-items/{item}/prerequisites/{prerequisite}', [RoadmapItemPrerequisiteController::class, 'destroy'])
        ->whereUuid('item')
        ->whereUuid('prerequisite');
});
