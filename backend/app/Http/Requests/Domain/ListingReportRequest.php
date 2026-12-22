<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** Số ngày của báo cáo lượt xem, lượt nhấp. */
class ListingReportRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['days' => ['sometimes', 'integer', Rule::in([7, 30, 90])]];
    }
}
