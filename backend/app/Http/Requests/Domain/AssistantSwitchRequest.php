<?php

namespace App\Http\Requests\Domain;

/** Bật hoặc tắt một loại lời mời của Passi. */
class AssistantSwitchRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['is_enabled' => ['required', 'boolean']];
    }
}
