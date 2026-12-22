<?php

namespace App\Http\Requests\Domain;

use App\Services\AssistantMessages;
use Illuminate\Validation\Validator;

/**
 * Kiểm tra câu chữ của Passi.
 *
 * The quick replies keep their number and what they do, only the words change. A placeholder must be one this set can
 * fill in: a mistyped {tên} would be shown to people as it is.
 */
class AssistantTemplateRequest extends ContentRequest
{
    protected function fields(): array
    {
        $code = $this->route('template')->code;
        $replies = AssistantMessages::defaults()[$code]['replies'] ?? [];
        $rules = ['message' => ['required', 'string', 'max:300'], 'replies' => ['present', 'array', 'size:'.count($replies)]];
        foreach ($replies as $index => $reply) {
            $rules["replies.$index"] = ['required', 'array:'.(isset($reply['ask']) ? 'label,ask' : 'label')];
            $rules["replies.$index.label"] = ['required', 'string', 'max:60'];
            if (isset($reply['ask'])) {
                $rules["replies.$index.ask"] = ['required', 'string', 'max:300'];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $allowed = AssistantMessages::allowed($this->route('template')->code);
            $texts = ['message' => $this->input('message')];
            foreach ((array) $this->input('replies') as $index => $reply) {
                $texts["replies.$index.label"] = $reply['label'] ?? null;
                $texts["replies.$index.ask"] = $reply['ask'] ?? null;
            }
            foreach ($texts as $field => $text) {
                if (! is_string($text)) {
                    continue;
                }
                $usable = str_ends_with($field, '.label') ? [] : $allowed;
                $unknown = array_diff(AssistantMessages::placeholders($text), $usable);
                if ($unknown !== [] || preg_match('/[{}]/', str_replace($usable, '', $text))) {
                    $validator->errors()->add($field, 'Biến không dùng được: '.(implode(', ', $unknown) ?: 'dấu ngoặc nhọn bị thiếu').'. '.($usable === [] ? 'Chỗ này không dùng biến.' : 'Các biến dùng được: '.implode(', ', $usable).'.'));
                }
            }
        }];
    }

    public function content(): array
    {
        $data = parent::content();
        // The key order MySQL keeps, so an unchanged text is seen as unchanged.
        $data['replies'] = array_map(function (array $reply): array {
            ksort($reply);

            return $reply;
        }, array_values($data['replies']));

        return $data;
    }
}
