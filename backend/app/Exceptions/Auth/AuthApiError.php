<?php

namespace App\Exceptions\Auth;

use Illuminate\Http\Exceptions\HttpResponseException;

/** AUTH-09: JSON error with a stable `code` the frontend relies on; not reported to the log. */
class AuthApiError
{
    public static function make(string $code, string $message, int $status, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(
            ['status' => 'error', 'code' => $code, 'message' => $message] + $extra,
            $status,
        ));
    }
}
