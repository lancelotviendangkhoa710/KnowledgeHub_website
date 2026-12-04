<?php

namespace App\Http\Requests\Auth;

class ResetPasswordRequest extends EmailRequest
{
    public function rules(): array
    {
        // reset-password/check sends no password.
        $password = $this->routeIs('password.check') ? [] : [
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        return parent::rules() + ['token' => ['required', 'string', 'max:255']] + $password;
    }

    public function messages(): array
    {
        return parent::messages() + [
            'token.required' => 'Thiếu mã đặt lại mật khẩu.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
            'password.confirmed' => 'Hai mật khẩu chưa khớp.',
        ];
    }
}
