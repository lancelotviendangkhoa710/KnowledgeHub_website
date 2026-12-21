<?php

// ╔══════════════════════════════════════════╗
// ║  Domain: Content                        ║
// ║  Owner:  TEAM_MEMBER_B (p2)             ║
// ║  CHỈ p2 được sửa file này               ║
// ╚══════════════════════════════════════════╝

use App\Http\Controllers\Content\ArticleAttachmentController;
use App\Http\Controllers\Content\ArticleController;
use App\Http\Controllers\Content\AssessmentQuestionController;
use App\Http\Controllers\Content\BookmarkController;
use App\Http\Controllers\Content\CareerOrientationController;
use App\Http\Controllers\Content\CategoryController;
use App\Http\Controllers\Content\PlacementTestController;
use App\Http\Controllers\Content\TagController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // ── Public Content Endpoints ───────────────────────────────────────────
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{slug}', [CategoryController::class, 'show']);

    Route::get('tags', [TagController::class, 'index']);

    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('articles/{slugOrId}', [ArticleController::class, 'show']);
    Route::get('articles/{article}/versions', [ArticleController::class, 'versions']);
    Route::get('versions/{version}/cover', [ArticleController::class, 'cover'])->whereUuid('version');
    Route::get('versions/{versionId}/attachments', [ArticleAttachmentController::class, 'index']);

    // ASM-02: placement test tracks and how many questions each level has (public)
    Route::get('assessment/tracks', [PlacementTestController::class, 'tracks']);

    // CAR-01: career orientation quiz (public, stateless: the client sends every answer)
    // No per-IP throttle: behind the proxy every guest shares one IP, so a cap would block everyone at once.
    // The step only reads a bundled JSON file (no database, no external call).
    Route::get('career/meta', [CareerOrientationController::class, 'meta']);
    Route::post('career/step', [CareerOrientationController::class, 'step']);

    // ── Authenticated Content Endpoints ────────────────────────────────────
    Route::middleware('auth:sanctum')->group(function () {
        // Bookmarks (Authenticated Users / Learners)
        Route::get('bookmarks', [BookmarkController::class, 'index']);
        Route::post('articles/{articleId}/bookmark', [BookmarkController::class, 'store']);
        Route::delete('articles/{articleId}/bookmark', [BookmarkController::class, 'destroy']);

        // Course administration and recovery.
        Route::get('contributor/courses', [ArticleController::class, 'managedIndex']);
        Route::post('contributor/courses/{article}/restore', [ArticleController::class, 'restore'])
            ->whereUuid('article')->withTrashed();

        // Articles Management (Contributors & Admins)
        Route::post('articles', [ArticleController::class, 'store']);
        Route::post('articles/{article}/versions', [ArticleController::class, 'update']);
        Route::post('articles/{article}/publish', [ArticleController::class, 'publish']);
        Route::post('articles/{article}/archive', [ArticleController::class, 'archive']);
        Route::delete('articles/{article}', [ArticleController::class, 'destroy']);

        // Tags Management (Contributors & Admins)
        Route::post('tags', [TagController::class, 'store']);

        // Attachments Management (Contributors & Admins)
        Route::post('versions/{version}/attachments', [ArticleAttachmentController::class, 'store']);
        Route::delete('attachments/{attachmentId}', [ArticleAttachmentController::class, 'destroy']);

        // Category Management (Admins only)
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

        // ASM-01: placement-test question bank (Contributors manage their own, Admins all)
        Route::get('assessment/questions', [AssessmentQuestionController::class, 'index']);
        Route::post('assessment/questions', [AssessmentQuestionController::class, 'store']);
        Route::get('assessment/questions/{question}', [AssessmentQuestionController::class, 'show'])->whereUuid('question');
        Route::put('assessment/questions/{question}', [AssessmentQuestionController::class, 'update'])->whereUuid('question');
        Route::post('assessment/questions/{question}/publish', [AssessmentQuestionController::class, 'publish'])->whereUuid('question');
        Route::post('assessment/questions/{question}/archive', [AssessmentQuestionController::class, 'archive'])->whereUuid('question');
        Route::delete('assessment/questions/{question}', [AssessmentQuestionController::class, 'destroy'])->whereUuid('question');

        // ASM-02: take the placement test (any signed-in user), see own results
        Route::get('assessment/tracks/{track}/questions', [PlacementTestController::class, 'questions'])
            ->middleware('throttle:30,1,placement-questions');
        Route::post('assessment/attempts', [PlacementTestController::class, 'store'])
            ->middleware('throttle:20,1,placement-attempts');
        Route::get('assessment/attempts', [PlacementTestController::class, 'index']);
        Route::get('assessment/attempts/{attempt}', [PlacementTestController::class, 'show'])->whereUuid('attempt');
    });
});

