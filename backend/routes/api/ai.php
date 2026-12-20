<?php

use App\Http\Controllers\AI\ConversationController;
use App\Http\Controllers\AI\CompanionRoadmapController;
use App\Http\Controllers\AI\FormRoadmapController;
use App\Http\Controllers\AI\MessageController;
use App\Http\Controllers\AI\RetentionPurgeController;
use App\Http\Controllers\AI\RoadmapGenerationController;
use App\Http\Controllers\AI\UserMemoryController;
use App\Http\Controllers\AI\NotebookDocumentController;
use App\Http\Controllers\AI\AgentCourseDraftController;
use App\Http\Controllers\AI\AdminAgentController;
use Illuminate\Support\Facades\Route;

// Internal retention trigger for hosts without a scheduler. Protected by
// X-Retention-Token (RETENTION_CRON_TOKEN), not Sanctum, and rate-limited.
Route::post('/internal/ai/purge-deleted-users', RetentionPurgeController::class);

// AI service routes. AI-05 route/schema owner is TEAM_MEMBER_C; AI-01..03 owner must be
// assigned in docs/team/OWNERSHIP.md before merge (still TBD at the time of writing).

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/ai/companion/quick-chat', \App\Http\Controllers\AI\QuickChatController::class)->middleware('throttle:20,1,quick-chat');
    // Role-scoped agent workflows. Laravel validates every action and owns all writes.
    // Each route gets its own throttle prefix: the default limiter keys on the
    // user id alone, so one shared counter would let a cheap route starve the rest.
    Route::post('/ai/agents/courses/discover', [AgentCourseDraftController::class, 'discover'])->middleware('throttle:6,1,agent-playlists');
    Route::post('/ai/agents/courses/page', [AgentCourseDraftController::class, 'page'])->middleware('throttle:30,1,agent-playlist-pages');
    Route::get('/ai/agents/courses/drafts', [AgentCourseDraftController::class, 'index']);
    Route::post('/ai/agents/courses/drafts', [AgentCourseDraftController::class, 'store'])->middleware('throttle:3,1,agent-course');
    Route::get('/ai/agents/courses/drafts/{draft}', [AgentCourseDraftController::class, 'show'])->whereUuid('draft');
    Route::get('/ai/agents/courses/drafts/{draft}/videos', [AgentCourseDraftController::class, 'videos'])->whereUuid('draft');
    Route::patch('/ai/agents/courses/drafts/{draft}', [AgentCourseDraftController::class, 'update'])->whereUuid('draft');
    Route::post('/ai/agents/courses/drafts/{draft}/retry', [AgentCourseDraftController::class, 'retry'])->whereUuid('draft');
    Route::post('/ai/agents/courses/drafts/{draft}/rescan', [AgentCourseDraftController::class, 'rescan'])->whereUuid('draft');
    Route::post('/ai/agents/courses/drafts/{draft}/publish', [AgentCourseDraftController::class, 'publish'])->whereUuid('draft');
    Route::post('/ai/agents/admin/plan', [AdminAgentController::class, 'plan'])->middleware('throttle:10,1,agent-admin-plan');
    Route::post('/ai/agents/admin/confirm', [AdminAgentController::class, 'confirm'])->middleware('throttle:10,1,agent-admin-confirm');

    // AI-05 Roadmap Assistant - TEAM_MEMBER_C
    Route::post('/ai/roadmaps/preview', [RoadmapGenerationController::class, 'preview']);
    Route::post('/ai/roadmaps/confirm', [RoadmapGenerationController::class, 'confirm']);
    Route::post('/ai/roadmaps/form-preview', [FormRoadmapController::class, 'preview']);
    Route::post('/ai/roadmaps/form-confirm', [FormRoadmapController::class, 'confirm']);

    // AI-05 Companion flow; owner-scoped conversation context and signed preview.
    Route::post('/ai/conversations/{conversation}/roadmaps/preview', [CompanionRoadmapController::class, 'preview'])
        ->whereUuid('conversation');
    Route::post('/ai/conversations/{conversation}/roadmaps/confirm', [CompanionRoadmapController::class, 'confirm'])
        ->whereUuid('conversation');


    Route::get('/ai/notebook/documents', [NotebookDocumentController::class, 'index']);
    Route::post('/ai/notebook/documents', [NotebookDocumentController::class, 'store']);
    Route::get('/ai/notebook/documents/{document}', [NotebookDocumentController::class, 'show'])->whereUuid('document');
    Route::delete('/ai/notebook/documents/{document}', [NotebookDocumentController::class, 'destroy'])->whereUuid('document');
    Route::post('/ai/notebook/documents/{document}/retry', [NotebookDocumentController::class, 'retry'])->whereUuid('document');
    Route::post('/ai/notebook/query', [NotebookDocumentController::class, 'query']);

    // AI-01 Conversations
    Route::get('/ai/conversations', [ConversationController::class, 'index']);
    Route::post('/ai/conversations', [ConversationController::class, 'store']);
    Route::get('/ai/conversations/{conversation}', [ConversationController::class, 'show'])
        ->whereUuid('conversation');
    Route::patch('/ai/conversations/{conversation}', [ConversationController::class, 'update'])
        ->whereUuid('conversation');
    Route::delete('/ai/conversations/{conversation}', [ConversationController::class, 'destroy'])
        ->whereUuid('conversation');

    // AI-02 Message History
    Route::get('/ai/conversations/{conversation}/messages', [MessageController::class, 'index'])
        ->whereUuid('conversation');
    Route::post('/ai/conversations/{conversation}/messages', [MessageController::class, 'store'])
        ->whereUuid('conversation');

    // AI-03 User Memory
    Route::get('/ai/memories', [UserMemoryController::class, 'index']);
    Route::post('/ai/memories', [UserMemoryController::class, 'store']);
    Route::patch('/ai/memories/{memory}', [UserMemoryController::class, 'update'])
        ->whereUuid('memory');
    Route::delete('/ai/memories/{memory}', [UserMemoryController::class, 'destroy'])
        ->whereUuid('memory');
});
