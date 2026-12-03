<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** Kiểm tra dữ liệu đăng nhập Google. */
class GoogleLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['access_token' => ['required', 'string', 'max:4096'], 'remember' => ['sometimes', 'boolean']];
    }
}
