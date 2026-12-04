<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\AuthApiError;
use App\Mail\Auth\VerifyEmailMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** AUTH-09: signed 60-minute verification links that point at the web app (ADR 2026-11-21). */
class EmailVerificationService
{
    public function send(User $user): void
    {
        $signed = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
            absolute: false,
        );

        AccountMailer::send($user, new VerifyEmailMail($user->name, AccountMailer::link('/verify-email?'.parse_url($signed, PHP_URL_QUERY))));
    }

    /** Only pending accounts have anything to verify. */
    public function resend(string $email): void
    {
        $user = User::query()->where('email', $email)->where('status', 'pending')->first();
        if ($user) {
            $this->send($user);
        }
    }

    /** @return string "verified" or "already_verified" */
    public function verify(array $link): string
    {
        $invalid = fn () => AuthApiError::make('link_invalid', 'Liên kết xác thực không đúng.', 422);

        // Key order must match the one the URL generator signed (sorted).
        $query = [];
        foreach (['expires', 'hash', 'id', 'signature'] as $key) {
            if (! is_scalar($link[$key] ?? null)) {
                throw $invalid();
            }
            $query[$key] = (string) $link[$key];
        }

        $signed = Request::create(route('verification.verify', [], false).'?'.http_build_query($query));
        if (! URL::hasCorrectSignature($signed, false) || ! Str::isUuid($query['id'])) {
            throw $invalid();
        }
        if (! URL::signatureHasNotExpired($signed)) {
            throw AuthApiError::make('link_expired', 'Liên kết xác thực đã hết hạn.', 422);
        }

        $password = $link['password'] ?? null;

        return DB::transaction(function () use ($query, $invalid, $password): string {
            // Locked so a concurrent admin status change is not overwritten.
            $user = User::query()->whereKey($query['id'])->lockForUpdate()->first();
            if (! $user || ! hash_equals(sha1($user->email), $query['hash'])) {
                throw $invalid();
            }

            if ($user->email_verified_at && $user->status !== 'pending') {
                return 'already_verified';
            }

            // The mailbox alone is not enough: whoever registered may not be its owner.
            if ($user->status === 'pending') {
                $this->assertRegistrationPassword($user, $password);
            }

            $user->email_verified_at ??= now();
            // Never lifts inactive or banned.
            if ($user->status === 'pending') {
                $user->status = 'active';
            }
            $user->save();

            return 'verified';
        });
    }

    private function assertRegistrationPassword(User $user, mixed $password): void
    {
        if (! is_string($password) || $password === '') {
            throw AuthApiError::make('password_required', 'Nhập mật khẩu đã đặt khi đăng ký.', 422, ['email' => $user->email]);
        }

        $key = 'verify-password:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw LoginAttempts::tooMany(RateLimiter::availableIn($key));
        }
        if (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, 900);

            throw AuthApiError::make('wrong_password', 'Mật khẩu không đúng.', 422);
        }
        RateLimiter::clear($key);
    }
}
