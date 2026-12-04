<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Auth\AuthService;
use App\Services\Auth\EmailVerificationService;
use App\Services\Auth\LoginAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\TransientToken;

use function Illuminate\Support\defer;

class AuthController extends Controller
{
    public function __construct(
        private AuthService $authService,
        private EmailVerificationService $verification,
        private LoginAttempts $attempts,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $this->authorize('register', User::class);

        $user = $this->authService->register($request->validated());

        defer(fn () => $this->verification->send($user));

        return response()->json([
            'status' => 'success',
            'message' => 'Đã tạo tài khoản. Hãy mở thư xác thực để kích hoạt tài khoản.',
            'data' => ['email' => $user->email],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $this->authorize('login', User::class);

        $email = $request->validated('email');
        $captcha = $request->input('captcha_token');
        $this->attempts->guard($email, $request->ip(), $captcha);

        try {
            $result = $this->authService->login(
                $email,
                $request->validated('password'),
                ! $this->isCookieSession($request),
            );
        } catch (ValidationException $exception) {
            $this->attempts->failed($email, $request->ip(), $captcha);

            throw $exception;
        }
        $this->attempts->clear($email, $request->ip());

        // Web app (stateful request): the session cookie is the credential, no token in JSON.
        if ($this->isCookieSession($request)) {
            $this->authService->startWebSession($request, $result['user']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Signed in successfully.',
            'data' => array_filter([
                'user' => $this->userData($result['user']),
                'token' => $result['token']?->plainTextToken,
            ]),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authorize('logout', User::class);

        // Decide by the credential that authenticated this request, not by Origin: a bearer token
        // sent from a stateful origin must still be revoked.
        if ($request->hasSession() && $request->user()->currentAccessToken() instanceof TransientToken) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $this->authService->logout($request->user(), $request->bearerToken());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Signed out successfully.',
            'data' => null,
        ]);
    }

    private function isCookieSession(Request $request): bool
    {
        return $request->hasSession() && EnsureFrontendRequestsAreStateful::fromFrontend($request);
    }

    private function userData(object $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ];
    }
}
