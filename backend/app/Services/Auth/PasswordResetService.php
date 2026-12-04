<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\AuthApiError;
use App\Mail\Auth\GoogleOnlyMail;
use App\Mail\Auth\ResetPasswordMail;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

/** AUTH-09: password recovery through Laravel's password broker (60 minutes, single use). */
class PasswordResetService
{
    public function __construct(private EmailVerificationService $verification) {}

    /** Runs after the response. Unknown, inactive and banned accounts get nothing. */
    public function sendLink(string $email): void
    {
        try {
            $user = User::query()->where('email', $email)->first();

            if ($user?->status === 'pending') {
                $this->verification->send($user);
            } elseif ($user?->status === 'active' && $user->isGoogleOnly()) {
                AccountMailer::send($user, new GoogleOnlyMail($user->name, AccountMailer::link('/login')));
            } elseif ($user?->status === 'active') {
                Password::broker()->sendResetLink(['email' => $email], function (User $user, string $token): void {
                    $query = http_build_query(['token' => $token, 'email' => $user->email]);
                    AccountMailer::send($user, new ResetPasswordMail($user->name, AccountMailer::link('/reset-password?'.$query)));
                });
            }
        } catch (Throwable $exception) {
            // Class only: a database message can contain the address.
            Log::error('Password reset request failed', ['error' => $exception::class]);
        }
    }

    public function assertValid(string $email, string $token): void
    {
        $user = User::query()->where('email', $email)->where('status', 'active')->first();

        if (! $user || ! Password::broker()->tokenExists($user, $token)) {
            throw $this->expired();
        }
    }

    /** Changes the password and ends every other credential of the account. */
    public function reset(array $credentials): void
    {
        DB::transaction(function () use ($credentials): void {
            // Row lock: two requests with the same link cannot both succeed.
            $active = User::query()->where('email', $credentials['email'])->lockForUpdate()->first()?->status === 'active';

            $status = $active ? Password::broker()->reset($credentials, function (User $user, string $password): void {
                // The new hash ends cookie sessions (Sanctum AuthenticateSession).
                $user->forceFill(['password' => $password, 'has_password' => true])->save();
                $user->tokens()->delete();
            }) : null;

            if ($status !== PasswordBroker::PASSWORD_RESET) {
                throw $this->expired();
            }
        });
    }

    private function expired(): HttpResponseException
    {
        return AuthApiError::make('link_expired', 'Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được dùng.', 422);
    }
}
