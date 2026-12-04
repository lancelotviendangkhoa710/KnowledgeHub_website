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
    /** Never inactive or banned. */
    private const RESETTABLE = ['active', 'pending'];

    /** Runs after the response. Unknown, inactive and banned accounts get nothing. */
    public function sendLink(string $email): void
    {
        try {
            $user = User::query()->where('email', $email)->first();

            if ($user?->status === 'active' && $user->isGoogleOnly()) {
                AccountMailer::send($user, new GoogleOnlyMail($user->name, AccountMailer::link('/login')));
            } elseif (in_array($user?->status, self::RESETTABLE, true)) {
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
        $user = User::query()->where('email', $email)->whereIn('status', self::RESETTABLE)->first();

        if (! $user || ! Password::broker()->tokenExists($user, $token)) {
            throw $this->expired();
        }
    }

    /** Changes the password and ends every other credential of the account. */
    public function reset(array $credentials): void
    {
        DB::transaction(function () use ($credentials): void {
            // Row lock: two requests with the same link cannot both succeed.
            $status = User::query()->where('email', $credentials['email'])->lockForUpdate()->first()?->status;
            $allowed = in_array($status, self::RESETTABLE, true);

            $result = $allowed ? Password::broker()->reset($credentials, function (User $user, string $password): void {
                // The new hash ends cookie sessions (Sanctum AuthenticateSession).
                $user->forceFill(['password' => $password, 'has_password' => true]);
                // The link proves the mailbox, so a reset also finishes verification.
                if ($user->status === 'pending') {
                    $user->forceFill(['status' => 'active', 'email_verified_at' => now()]);
                }
                $user->save();
                $user->tokens()->delete();
            }) : null;

            if ($result !== PasswordBroker::PASSWORD_RESET) {
                throw $this->expired();
            }
        });
    }

    private function expired(): HttpResponseException
    {
        return AuthApiError::make('link_expired', 'Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được dùng.', 422);
    }
}
