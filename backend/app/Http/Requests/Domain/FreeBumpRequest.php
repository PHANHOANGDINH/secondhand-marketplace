<?php

namespace App\Http\Requests\Domain;

/** Tin được dùng lượt đẩy miễn phí của Cửa hàng Pro. */
class FreeBumpRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['product_id' => ['required', 'integer', 'min:1']];
    }
}
