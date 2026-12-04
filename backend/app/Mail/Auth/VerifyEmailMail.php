<?php

namespace App\Mail\Auth;

class VerifyEmailMail extends AuthMail
{
    protected const SUBJECT = 'Xác thực email để bắt đầu dùng KnowledgeHub';

    protected const TEMPLATE = 'verify';
}
