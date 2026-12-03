<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra lý do (dùng khi xóa danh mục). */
class ReasonRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
