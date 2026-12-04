<?php

namespace App\Services\Auth;

use App\Mail\Auth\AuthMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AccountMailer
{
    public static function send(User $user, AuthMail $mail): void
    {
        try {
            Mail::to($user->email)->send($mail);
        } catch (Throwable $exception) {
            // Class only: a transport message can contain the address.
            Log::error('Account email failed', ['mail' => $mail::class, 'user_id' => $user->id, 'error' => $exception::class]);
        }
    }

    public static function link(string $path): string
    {
        return rtrim((string) config('app.frontend_url'), '/').$path;
    }
}
