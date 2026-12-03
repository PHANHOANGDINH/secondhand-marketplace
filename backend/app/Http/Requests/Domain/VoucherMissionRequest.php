<?php

namespace App\Http\Requests\Domain;

use App\Services\DecimalPrice;
use Illuminate\Validation\Rule;

/** Kiểm tra nhiệm vụ mới. */
class VoucherMissionRequest extends DomainRequest
{
    public function rules(): array
    {
        $percent = $this->input('reward_type') === 'PERCENT';

        return [
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'min_order_amount' => ['required', new DecimalPrice(allowZero: true)],
            'reward_type' => ['required', Rule::in(['PERCENT', 'FIXED'])],
            'reward_value' => ['required', new DecimalPrice, ...($percent ? ['numeric', 'max:100'] : [])],
            'reward_max_discount' => [$percent ? 'nullable' : 'prohibited', new DecimalPrice],
            'reward_min_order' => ['sometimes', new DecimalPrice(allowZero: true)],
            'valid_days' => ['required', 'integer', 'between:1,365'],
            'max_awards' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at', 'after:now'],
        ];
    }
}
