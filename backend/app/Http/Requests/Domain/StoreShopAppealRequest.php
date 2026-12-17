<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra kháng nghị mới. */
class StoreShopAppealRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['message' => ['required', 'string', 'min:20', 'max:2000'], 'sanction_id' => ['nullable', 'integer', 'min:1']];
    }
}
