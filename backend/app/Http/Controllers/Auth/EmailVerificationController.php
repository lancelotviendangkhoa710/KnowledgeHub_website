<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\EmailRequest;
use App\Services\Auth\EmailCooldown;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

class EmailVerificationController extends Controller
{
    public function __construct(private EmailVerificationService $verification) {}

    public function resend(EmailRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        EmailCooldown::claim('verify-resend', $email, $request->ip());

        // Looked up and sent after the response, so timing does not reveal whether the account exists.
        defer(fn () => $this->verification->resend($email));

        return response()->json([
            'status' => 'success',
            'message' => 'Nếu email này chưa được xác thực, bạn sẽ nhận được thư xác thực mới trong vài phút.',
        ], 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $status = $this->verification->verify($request->all());

        return response()->json([
            'status' => $status,
            'message' => $status === 'verified' ? 'Email đã được xác thực.' : 'Email đã được xác thực trước đó.',
        ]);
    }
}
