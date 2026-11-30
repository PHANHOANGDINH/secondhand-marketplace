<?php

namespace App\Http\Requests\Domain;

class StoreShopAppealRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['message' => ['required', 'string', 'min:20', 'max:2000']];
    }
}
