<?php

namespace App\Http\Requests\Domain;

use App\Services\DecimalPrice;

/**
 * Kiểm tra báo chuyển khoản phí của người bán.
 *
 * The seller reports a bank transfer of the platform fee; a photo of the receipt is optional (multipart).
 */
class FeeClaimRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', new DecimalPrice],
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'receipt' => ['sometimes', 'nullable', 'bail', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'extensions:jpg,jpeg,png,webp', 'max:'.config('commission.receipt_max_kilobytes')],
        ];
    }
}
