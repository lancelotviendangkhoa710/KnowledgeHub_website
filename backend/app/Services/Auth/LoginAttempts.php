<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\AuthApiError;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\RateLimiter;

/** AUTH-09: failed logins per email and IP. CAPTCHA from the 3rd failure, 15-minute lock at the 10th. */
class LoginAttempts
{
    private const CAPTCHA_AT = 3;

    private const LOCK_AT = 10;

    private const WINDOW = 900;

    public function __construct(private Turnstile $turnstile) {}

    /** Before the password is checked. */
    public function guard(string $email, ?string $ip, mixed $captchaToken): void
    {
        $this->refuseIfLocked($email, $ip);

        if ($this->turnstile->enabled() && RateLimiter::attempts($this->key($email, $ip)) >= self::CAPTCHA_AT) {
            if (blank($captchaToken)) {
                throw $this->captchaRequired();
            }
            $this->turnstile->verify($captchaToken, ClientIp::public($ip));
        }
    }

    /** Counts a wrong password; returns when the usual "invalid credentials" answer should be sent. */
    public function failed(string $email, ?string $ip, mixed $captchaToken): void
    {
        $key = $this->key($email, $ip);
        $count = RateLimiter::hit($key, self::WINDOW);

        if ($count >= self::LOCK_AT) {
            RateLimiter::clear($key);
            RateLimiter::hit($key.':lock', self::WINDOW);
            $this->refuseIfLocked($email, $ip);
        }

        if ($this->turnstile->enabled() && $count >= self::CAPTCHA_AT && blank($captchaToken)) {
            throw $this->captchaRequired();
        }
    }

    public function clear(string $email, ?string $ip): void
    {
        RateLimiter::clear($this->key($email, $ip));
    }

    public static function tooMany(int $retryAfter): HttpResponseException
    {
        return AuthApiError::make('too_many_attempts', 'Bạn đã thử quá nhiều lần. Vui lòng đợi rồi thử lại.', 429, ['retry_after' => $retryAfter]);
    }

    private function refuseIfLocked(string $email, ?string $ip): void
    {
        $lock = $this->key($email, $ip).':lock';
        if (RateLimiter::tooManyAttempts($lock, 1)) {
            throw self::tooMany(RateLimiter::availableIn($lock));
        }
    }

    private function captchaRequired(): HttpResponseException
    {
        return AuthApiError::make('captcha_required', 'Vui lòng xác nhận CAPTCHA để tiếp tục đăng nhập.', 422);
    }

    private function key(string $email, ?string $ip): string
    {
        return 'login-failures:'.sha1($email.'|'.$ip);
    }
}
