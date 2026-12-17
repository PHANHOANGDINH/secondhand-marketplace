<?php

namespace App\Http\Requests\Domain;

use App\Enums\ShopSanctionType;
use Illuminate\Validation\Rule;

/** Quyết định một tố cáo gian hàng. */
class DecideReportRequest extends DomainRequest
{
    public function rules(): array
    {
        $timed = collect(ShopSanctionType::cases())->filter->timed()->map->value->implode(',');

        return [
            'expected_status' => ['required', Rule::in(['PENDING', 'IN_REVIEW'])],
            'decision' => ['required', Rule::in(['DISMISS', ...array_map(fn (ShopSanctionType $t): string => $t->value, ShopSanctionType::cases())])],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'days' => ['required_if:decision,'.$timed, 'prohibited_unless:decision,'.$timed, 'nullable', 'integer', 'min:1', 'max:365'],
        ];
    }

    public function messages(): array
    {
        return ['expected_status.*' => 'Tố cáo đã được xử lý. Vui lòng tải lại.', 'decision.*' => 'Vui lòng chọn cách xử lý.', 'reason.*' => 'Vui lòng ghi lý do (5–1.000 ký tự).',
            'days.required_if' => 'Vui lòng nhập số ngày.', 'days.prohibited_unless' => 'Cách xử lý này không có thời hạn.', 'days.*' => 'Số ngày từ 1 đến 365.'];
    }
}
