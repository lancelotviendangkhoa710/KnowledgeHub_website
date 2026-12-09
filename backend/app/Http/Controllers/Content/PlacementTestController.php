<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\SubmitPlacementTestRequest;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestion;
use App\Services\Content\PlacementTestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** ASM-02: placement test for newcomers (take the test, see the result and past attempts). */
class PlacementTestController extends Controller
{
    public function __construct(private readonly PlacementTestService $placement) {}

    public function tracks(): JsonResponse
    {
        return $this->ok('Placement tracks retrieved successfully.', $this->placement->tracks(), [
            'per_level' => PlacementTestService::PER_LEVEL,
            'min_per_level' => PlacementTestService::MIN_PER_LEVEL,
            'pass_rate' => PlacementTestService::PASS_RATE,
        ]);
    }

    public function questions(string $track): JsonResponse
    {
        abort_unless(array_key_exists($track, AssessmentQuestion::TRACKS), Response::HTTP_NOT_FOUND);

        return $this->ok('Placement questions retrieved successfully.', $this->placement->questions($track));
    }

    public function store(SubmitPlacementTestRequest $request): JsonResponse
    {
        $attempt = $this->placement->grade($request->user(), $request->validated('track'), $request->validated('answers'));

        return $this->ok('Placement test graded.', $attempt, status: Response::HTTP_CREATED);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->ok('Placement attempts retrieved successfully.', $this->placement->history($request->user()));
    }

    public function show(Request $request, AssessmentAttempt $attempt): JsonResponse
    {
        abort_unless($attempt->user_id === $request->user()->id, Response::HTTP_NOT_FOUND);

        return $this->ok('Placement attempt retrieved successfully.', $attempt);
    }

    private function ok(string $message, mixed $data, array $meta = [], int $status = Response::HTTP_OK): JsonResponse
    {
        $body = ['status' => 'success', 'message' => $message, 'data' => $data];
        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }
}
