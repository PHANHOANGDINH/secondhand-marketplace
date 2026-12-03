<?php

namespace App\Http\Requests\Domain;

use App\Enums\ReturnStatus;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra một bước xử lý trả hàng.
 *
 * One step of a return. Which actions a role may take is checked by ReturnService.
 */
class ReturnActionRequest extends DomainRequest
{
    public function rules(): array
    {
        $action = (string) $this->input('action');
        $admin = $this->is('api/v1/admin/*');
        $needsReason = in_array($action, ['reject', 'dispute'], true) || ($admin && $action === 'approve');

        return [
            'action' => ['required', Rule::in(['cancel', 'ship', 'dispute', 'approve', 'reject', 'receive', 'refund'])],
            'expected_status' => ['required', Rule::enum(ReturnStatus::class)],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'max:1000'],
            'carrier' => [$action === 'ship' ? 'required' : 'prohibited', 'string', 'max:100'],
            'tracking_code' => [$action === 'ship' ? 'required' : 'prohibited', 'string', 'max:100'],
            'reference' => [$action === 'refund' ? 'required' : 'prohibited', 'string', 'max:100'],
            'fee_payer' => [$admin && $action === 'approve' ? 'required' : 'prohibited', Rule::in(['BUYER', 'SELLER'])],
        ];
    }
}
