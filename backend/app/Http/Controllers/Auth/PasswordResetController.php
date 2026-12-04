<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\EmailRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\Auth\EmailCooldown;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\JsonResponse;

use function Illuminate\Support\defer;

class PasswordResetController extends Controller
{
    public function __construct(private PasswordResetService $passwords) {}

    public function forgot(EmailRequest $request): JsonResponse
    {
        $this->authorize('recoverAccess', User::class);
        $email = $request->validated('email');
        EmailCooldown::claim('forgot-password', $email, $request->ip());

        // All account work happens after the response, so every case takes the same time.
        defer(fn () => $this->passwords->sendLink($email));

        return $this->success('Nếu email này đã đăng ký, bạn sẽ nhận được thư hướng dẫn trong vài phút.');
    }

    public function check(ResetPasswordRequest $request): JsonResponse
    {
        $this->passwords->assertValid($request->validated('email'), $request->validated('token'));

        return $this->success('Liên kết còn hiệu lực.');
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $this->authorize('recoverAccess', User::class);
        $this->passwords->reset($request->safe()->only(['email', 'token', 'password']));

        return $this->success('Đã đổi mật khẩu. Các thiết bị khác đã được đăng xuất.');
    }

    private function success(string $message): JsonResponse
    {
        return response()->json(['status' => 'success', 'message' => $message, 'data' => null]);
    }
}
