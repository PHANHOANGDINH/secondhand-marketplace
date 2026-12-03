<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra tham số danh sách video khám phá. */
class VideoDiscoveryRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:24']];
    }
}
