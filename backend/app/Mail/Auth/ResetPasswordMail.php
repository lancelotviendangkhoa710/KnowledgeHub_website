<?php

namespace App\Mail\Auth;

class ResetPasswordMail extends AuthMail
{
    protected const SUBJECT = 'Đặt lại mật khẩu KnowledgeHub';

    protected const TEMPLATE = 'reset-password';
}
