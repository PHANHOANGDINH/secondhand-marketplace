<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** Kiểm tra mốc của gợi ý: đã thấy, đã bấm, đã đóng. */
class MarkAssistantNudgeRequest extends AssistantVisitorRequest
{
    public function rules(): array
    {
        return ['event' => ['required', Rule::in(['shown', 'clicked', 'dismissed'])]];
    }
}
