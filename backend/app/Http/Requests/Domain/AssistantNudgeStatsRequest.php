<?php

namespace App\Http\Requests\Domain;

/** Quản trị xem tỉ lệ bấm lời mời của Passi trong N ngày (1–365). */
class AssistantNudgeStatsRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['days' => ['sometimes', 'integer', 'min:1', 'max:365']];
    }
}
