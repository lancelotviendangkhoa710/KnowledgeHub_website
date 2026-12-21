<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AdminReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReportController extends Controller
{
    public function show(Request $request, AdminReportService $reports): JsonResponse
    {
        $this->authorize('viewAny', User::class);
        $input = $request->validate(['days' => 'sometimes|integer|in:7,30,90', 'page' => 'sometimes|integer|min:1', 'filter' => 'sometimes|in:all,never,period']);
        return response()->json(['status' => 'success', 'data' => $reports->report((int) ($input['days'] ?? 30), (int) ($input['page'] ?? 1), $input['filter'] ?? 'all')]);
    }

    public function visit(Request $request, AdminReportService $reports): JsonResponse
    {
        $this->authorize('viewProfile', User::class);
        $reports->recordVisit($request->user());

        return response()->json(['status' => 'success']);
    }
}
