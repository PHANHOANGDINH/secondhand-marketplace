<?php

namespace App\Http\Requests\Domain;

/**
 * Kiểm tra tháng cần xem doanh thu sàn.
 *
 * Admin finance: `month` (YYYY-MM) picks the month of the totals; empty means this month.
 */
class FinanceMonthRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/D']];
    }
}
