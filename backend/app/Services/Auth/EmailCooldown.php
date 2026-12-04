<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\AuthApiError;
use Illuminate\Support\Facades\Cache;

/** One account email per address and per public IP every 60 seconds, whether or not the account exists. */
class EmailCooldown
{
    private const SECONDS = 60;

    public static function claim(string $action, string $email, ?string $ip): void
    {
        $keys = [$action.':email:'.sha1($email)];
        if ($public = ClientIp::public($ip)) {
            $keys[] = $action.':ip:'.$public;
        }

        $claimed = [];
        foreach ($keys as $key) {
            // add() is atomic, so two requests arriving together cannot both pass.
            if (! Cache::add($key, now()->timestamp + self::SECONDS, self::SECONDS)) {
                $retry = max(1, (int) Cache::get($key) - now()->timestamp);
                array_map(Cache::forget(...), $claimed);

                throw AuthApiError::make('resend_cooldown', "Vui lòng đợi {$retry} giây rồi thử lại.", 429, ['retry_after' => $retry]);
            }
            $claimed[] = $key;
        }
    }
}
