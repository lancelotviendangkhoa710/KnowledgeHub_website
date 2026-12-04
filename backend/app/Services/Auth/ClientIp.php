<?php

namespace App\Services\Auth;

class ClientIp
{
    /** Null for internal addresses: behind a proxy they are shared by every visitor. */
    public static function public(?string $ip): ?string
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false ? $ip : null;
    }
}
