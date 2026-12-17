<?php

namespace App\Http\Requests\Domain;

use App\Enums\ReturnStatus;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra một bước xử lý trả hàng.
 *
 * One step of a return, by the buyer or the seller. Which actions a role may take is checked by ReturnService.
 */
class ReturnActionRequest extends DomainRequest
{
    public function rules(): array
    {
        $action = (string) $this->input('action');
        $needsReason = $action === 'reject';

        return [
            'action' => ['required', Rule::in(['cancel', 'ship', 'approve', 'reject', 'receive', 'refund'])],
            'expected_status' => ['required', Rule::enum(ReturnStatus::class)],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'max:1000'],
            'carrier' => [$action === 'ship' ? 'required' : 'prohibited', 'string', 'max:100'],
            'tracking_code' => [$action === 'ship' ? 'required' : 'prohibited', 'string', 'max:100'],
            'reference' => [$action === 'refund' ? 'required' : 'prohibited', 'string', 'max:100'],
        ];
    }
}
