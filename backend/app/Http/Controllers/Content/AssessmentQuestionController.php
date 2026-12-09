<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\SaveAssessmentQuestionRequest;
use App\Models\AssessmentQuestion;
use App\Services\Content\AssessmentQuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** ASM-01: question bank of the placement test, managed in Studio. */
class AssessmentQuestionController extends Controller
{
    public function __construct(private readonly AssessmentQuestionService $questions) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->questions->canWrite($request->user()), Response::HTTP_FORBIDDEN);
        $filters = $request->validate([
            'track' => ['sometimes', 'string', Rule::in(array_keys(AssessmentQuestion::TRACKS))],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'published', 'archived'])],
            'level' => ['sometimes', 'string', Rule::in(AssessmentQuestion::LEVELS)],
            'q' => ['sometimes', 'string', 'max:100'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Assessment questions retrieved successfully.',
            'data' => $this->questions->list($request->user(), $filters),
            'meta' => ['tracks' => AssessmentQuestion::TRACKS, 'levels' => AssessmentQuestion::LEVELS],
        ]);
    }

    public function show(Request $request, AssessmentQuestion $question): JsonResponse
    {
        $this->authorizeManage($request, $question);

        return $this->ok('Assessment question retrieved successfully.', $question->load(['options', 'author:id,name']));
    }

    public function store(SaveAssessmentQuestionRequest $request): JsonResponse
    {
        $question = $this->questions->create($request->user(), $request->validated());

        return $this->ok('Assessment question created as a draft.', $question, Response::HTTP_CREATED);
    }

    public function update(SaveAssessmentQuestionRequest $request, AssessmentQuestion $question): JsonResponse
    {
        $this->authorizeManage($request, $question);

        return $this->ok('Assessment question updated successfully.', $this->questions->update($question, $request->validated()));
    }

    public function publish(Request $request, AssessmentQuestion $question): JsonResponse
    {
        $this->authorizeManage($request, $question);

        return $this->ok('Assessment question published.', $this->questions->publish($question));
    }

    public function archive(Request $request, AssessmentQuestion $question): JsonResponse
    {
        $this->authorizeManage($request, $question);

        return $this->ok('Assessment question archived.', $this->questions->archive($question));
    }

    public function destroy(Request $request, AssessmentQuestion $question): Response
    {
        $this->authorizeManage($request, $question);
        $this->questions->delete($question);

        return response()->noContent();
    }

    private function authorizeManage(Request $request, AssessmentQuestion $question): void
    {
        // A foreign question looks absent, so ids of other contributors' questions are not revealed.
        abort_unless($this->questions->canManage($request->user(), $question), Response::HTTP_NOT_FOUND);
    }

    private function ok(string $message, mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return response()->json(['status' => 'success', 'message' => $message, 'data' => $data], $status);
    }
}
