<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** Kiểm tra yêu cầu đóng hoặc mở lại gian hàng. */
class ShopClosureRequest extends DomainRequest
{
    public function rules(): array
    {
        $close = $this->route()?->getActionMethod() === 'close';

        return $close
            ? ['expected_status' => ['required', Rule::in(['ACTIVE'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]
            : ['expected_status' => ['required', Rule::in(['CLOSED'])]];
    }
}
