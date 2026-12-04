<?php

namespace App\Mail\Auth;

class GoogleOnlyMail extends AuthMail
{
    protected const SUBJECT = 'Tài khoản KnowledgeHub của bạn đăng nhập bằng Google';

    protected const TEMPLATE = 'google-only';
}
