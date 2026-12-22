<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra lời giới thiệu trên trang Cửa hàng Pro. */
class ShopIntroductionRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['introduction' => ['present', 'nullable', 'string', 'max:5000']];
    }
}
