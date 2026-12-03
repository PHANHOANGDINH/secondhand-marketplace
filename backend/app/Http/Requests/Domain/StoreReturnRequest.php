<?php

namespace App\Http\Requests\Domain;

use App\Enums\ReturnReason;
use Illuminate\Validation\Rule;

/** Kiểm tra yêu cầu trả hàng mới. */
class StoreReturnRequest extends DomainRequest
{
    public function rules(): array
    {
        // Photos are the evidence when the buyer says the item does not match the sale.
        $evidence = ReturnReason::tryFrom((string) $this->input('reason'))?->sellerFault() === true;

        return [
            'quantity' => ['required', 'integer', 'between:1,99'],
            'reason' => ['required', Rule::enum(ReturnReason::class)],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'images' => [$evidence ? 'required' : 'nullable', 'array', 'max:'.config('returns.max_images')],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('returns.image_max_kilobytes')],
            'refund_account' => ['nullable', 'string', 'max:255'],
        ];
    }
}
