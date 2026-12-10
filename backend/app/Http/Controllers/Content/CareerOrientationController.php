<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\CareerStepRequest;
use App\Services\Content\CareerOrientationService;
use Illuminate\Http\JsonResponse;

/** CAR-01: career orientation quiz (public, nothing is stored). */
class CareerOrientationController extends Controller
{
    public function __construct(private readonly CareerOrientationService $career) {}

    public function meta(): JsonResponse
    {
        return response()->json(['status' => 'success', 'message' => 'Career orientation retrieved successfully.', 'data' => $this->career->meta()]);
    }

    public function step(CareerStepRequest $request): JsonResponse
    {
        $answers = array_map(
            fn (array $a) => ['question_id' => (string) $a['question_id'], 'option' => $a['option'] === null ? null : (int) $a['option']],
            $request->validated('answers') ?? [],
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Career orientation step computed.',
            'data' => $this->career->step($request->validated('major'), array_values($answers)),
        ]);
    }
}
