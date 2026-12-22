<?php

namespace App\Http\Requests\Domain;

use App\Models\AssistantSituation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Kiểm tra một tình huống Passi do quản trị viên tạo.
 *
 * Which page, how many seconds there (3 to 120), who sees it and between which dates. Creating one also writes its first
 * line (message and quick replies, as AssistantTemplateRequest checks them, with {khách} and {lời chào} only).
 */
class AssistantSituationRequest extends ContentRequest
{
    protected function fields(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'page' => ['required', Rule::in(AssistantSituation::PAGES)],
            'delay_seconds' => ['required', 'integer', 'min:3', 'max:120'],
            'audience' => ['required', Rule::in(AssistantSituation::AUDIENCES)],
            ...$this->schedule(),
        ];

        return $this->route('situation') ? $rules : [...$rules, 'message' => ['required', 'string', 'max:300'], ...AssistantTemplateRequest::replyRules()];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->route('situation') || $validator->errors()->isNotEmpty()) {
                return;
            }
            // The situation has no id yet: any "custom_…" code reads the same rules.
            AssistantTemplateRequest::checkWords($validator, 'custom_0', $this->input('message'), (array) $this->input('replies'));
            AssistantTemplateRequest::checkReplies($validator, 'custom_0', (array) $this->input('replies'), []);
        }];
    }

    /** Phần cài đặt của tình huống. */
    public function content(): array
    {
        return array_diff_key(parent::content(), ['message' => 1, 'replies' => 1]);
    }

    /** Câu đầu tiên của tình huống mới. */
    public function line(): array
    {
        $data = $this->validated();

        return ['message' => $data['message'], 'replies' => AssistantTemplateRequest::normalize($data['replies'], []), 'replies_custom' => true, 'is_enabled' => true];
    }
}
