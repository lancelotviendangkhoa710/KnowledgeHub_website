<?php

namespace App\Http\Controllers\AI;

use App\Exceptions\AI\AgentServiceException;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Services\AI\AgentAiClient;
use App\Services\AI\AgentCourseDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AgentCourseDraftController extends Controller
{
    public function __construct(private readonly AgentCourseDraftService $drafts, private readonly AgentAiClient $ai) {}

    public function discover(Request $request): JsonResponse
    {
        $this->allowed();
        $criteria = $request->validate($this->criteriaRules());
        try {
            $result = $this->ai->post('/v1/agents/course/discover', $criteria);
        } catch (AgentServiceException) {
            return response()->json(['status' => 'error', 'message' => 'Không tìm được playlist lúc này.'], 503);
        }
        return response()->json(['status' => 'success', 'data' => $result]);
    }

    public function page(Request $request): JsonResponse
    {
        $this->allowed();
        $data = $request->validate([
            'playlist_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{2,100}$/D'],
            'page_token' => ['nullable', 'string', 'max:256'],
        ]);
        try {
            $result = $this->ai->post('/v1/agents/course/page', $data);
        } catch (AgentServiceException) {
            return response()->json(['status' => 'error', 'message' => 'Không tải được video tiếp theo.'], 503);
        }
        return response()->json(['status' => 'success', 'data' => $result]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->allowed();
        return response()->json(['status' => 'success', 'data' => $this->drafts->list($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->allowed();
        $data = $request->validate([
            ...$this->criteriaRules(),
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'playlist_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{2,100}$/D'],
            'playlist_title' => ['required', 'string', 'min:1', 'max:200'],
            'excluded_video_ids' => ['sometimes', 'array'],
            'excluded_video_ids.*' => ['required', 'string', 'distinct', 'regex:/^[A-Za-z0-9_-]{11}$/D'],
        ]);
        return response()->json(['status' => 'success', 'data' => $this->drafts->start($request->user(), $data)], 202);
    }

    public function show(Request $request, string $draft): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => $this->drafts->show($request->user(), $draft)]);
    }

    public function videos(Request $request, string $draft): JsonResponse
    {
        $page = $request->validate(['page' => ['sometimes', 'integer', 'min:1']])['page'] ?? 1;
        return response()->json(['status' => 'success', 'data' => $this->drafts->videos($request->user(), $draft, (int) $page)]);
    }

    public function update(Request $request, string $draft): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:3', 'max:200'],
            'summary' => ['sometimes', 'string', 'min:10', 'max:2000'],
            'questions' => ['sometimes', 'array', 'min:5', 'max:10'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'excluded_video_ids' => ['sometimes', 'array'],
            'excluded_video_ids.*' => ['required', 'string', 'distinct', 'regex:/^[A-Za-z0-9_-]{11}$/D'],
        ]);
        return response()->json(['status' => 'success', 'data' => $this->drafts->update($request->user(), $draft, $data)]);
    }

    public function retry(Request $request, string $draft): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => $this->drafts->retry($request->user(), $draft)]);
    }

    public function rescan(Request $request, string $draft): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => $this->drafts->rescan($request->user(), $draft)]);
    }

    public function publish(Request $request, string $draft): JsonResponse
    {
        $this->allowed();
        return response()->json(['status' => 'success', 'data' => $this->drafts->publish($request->user(), $draft)], 201);
    }

    private function allowed(): void
    {
        abort_unless(config('services.ai.agent_courses_enabled'), 503);
        Gate::authorize('create', Article::class);
    }

    private function criteriaRules(): array
    {
        return [
            'topic' => ['required', 'string', 'min:3', 'max:200'],
            'goal' => ['required', 'string', 'min:3', 'max:500'],
            'level' => ['required', 'in:beginner,intermediate,advanced'],
            'language' => ['required', 'string', 'min:2', 'max:30'],
        ];
    }
}
