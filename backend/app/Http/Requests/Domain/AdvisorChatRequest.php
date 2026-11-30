<?php

namespace App\Http\Requests\Domain;

/** A question to the advisor chatbot, with the last few turns of the conversation (kept only in the browser). */
class AdvisorChatRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:2', 'max:500'],
            'history' => ['sometimes', 'array', 'max:10'],
            'history.*.role' => ['required', 'string', 'in:user,model'],
            'history.*.text' => ['required', 'string', 'max:2000'],
        ];
    }
}
