<?php

namespace App\Mail\Auth;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** AUTH-09: shared shape of the account emails (HTML and plain text). */
abstract class AuthMail extends Mailable
{
    protected const SUBJECT = '';

    protected const TEMPLATE = '';

    public function __construct(public string $name, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: static::SUBJECT);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.auth.'.static::TEMPLATE, text: 'emails.auth.'.static::TEMPLATE.'-text');
    }
}
