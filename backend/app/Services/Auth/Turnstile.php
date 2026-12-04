<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\AuthApiError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** AUTH-09: Cloudflare Turnstile verification. Fails closed (ADR 2026-11-21-captcha-turnstile). */
class Turnstile
{
    private const URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Off only when there is no secret on a developer or test machine. */
    public function enabled(): bool
    {
        return filled(config('services.turnstile.secret')) || ! app()->environment('local', 'testing');
    }

    public function verify(mixed $token, ?string $ip): void
    {
        if (! $this->enabled()) {
            return;
        }

        $secret = config('services.turnstile.secret');
        if (blank($secret)) {
            Log::error('Turnstile is not configured: TURNSTILE_SECRET_KEY is empty.');
            throw $this->unavailable();
        }

        // Cloudflare caps a token at 2048 characters.
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            throw $this->failed();
        }

        $payload = ['secret' => $secret, 'response' => $token];
        if ($ip !== null) {
            $payload['remoteip'] = $ip;
        }

        try {
            $response = Http::asForm()->connectTimeout(5)->timeout(5)->post(self::URL, $payload);
        } catch (ConnectionException) {
            Log::warning('Turnstile siteverify unreachable.');
            throw $this->unavailable();
        }

        if (! $response->successful() || ! is_bool($response->json('success'))) {
            Log::warning('Turnstile siteverify failed.', ['status' => $response->status()]);
            throw $this->unavailable();
        }

        if (! $response->json('success')) {
            throw $this->failed();
        }
    }

    private function failed(): HttpResponseException
    {
        return AuthApiError::make('captcha_failed', 'Chưa xác nhận CAPTCHA. Vui lòng thử lại.', 422);
    }

    private function unavailable(): HttpResponseException
    {
        return AuthApiError::make('captcha_unavailable', 'Chưa kiểm tra được CAPTCHA. Vui lòng thử lại sau.', 503);
    }
}
