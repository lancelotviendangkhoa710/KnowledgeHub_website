<?php

namespace App\Http\Middleware;

use App\Services\Auth\ClientIp;
use App\Services\Auth\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstile
{
    public function __construct(private Turnstile $turnstile) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->turnstile->verify($request->input('captcha_token'), ClientIp::public($request->ip()));

        return $next($request);
    }
}
