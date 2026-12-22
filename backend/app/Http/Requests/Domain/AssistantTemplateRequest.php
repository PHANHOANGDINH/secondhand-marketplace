<?php

namespace App\Http\Requests\Domain;

use App\Models\AssistantSituation;
use App\Services\AssistantMessages;
use Illuminate\Validation\Validator;

/**
 * Kiểm tra một câu của Passi: sửa câu có sẵn (PATCH) hoặc thêm câu vào một tình huống (POST, kèm `set`).
 *
 * At most three quick replies; each does one thing: 'to' opens a page of the site (a path beginning with "/", carrying
 * only what the set's first line carries, such as :slug), 'ask' asks Passi, 'remind' sets "Nhắc tôi" where the set's first
 * line has it. 'users' shows it to signed-in people only. A reply sent with its words only keeps what the reply at the same
 * place does now. A placeholder must be one this set can fill in: a mistyped {tên} would be shown to people as it is. The
 * pieces of other sentences (AssistantMessages::PARTS) keep their replies, only the words change.
 */
class AssistantTemplateRequest extends ContentRequest
{
    /** Mã bộ câu (thêm) hoặc mã câu (sửa). */
    public function code(): string
    {
        $set = $this->input('set');

        return $this->route('template')?->code ?? (is_string($set) ? $set : '');
    }

    protected function fields(): array
    {
        $code = $this->code();
        $rules = ['message' => ['required', 'string', 'max:300'], 'is_enabled' => ['sometimes', 'boolean']];
        if (! $this->route('template')) {
            $rules['set'] = ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) || ! self::addable($value)) {
                    $fail('Không thêm câu được vào tình huống này.');
                }
            }];
            if (! is_string($this->input('set')) || ! self::addable($code)) {
                return $rules;
            }
        }
        if (AssistantMessages::part($code)) {
            $replies = AssistantMessages::defaults()[AssistantMessages::set($code)]['replies'] ?? [];
            $rules['replies'] = ['present', 'array', 'size:'.count($replies)];
            foreach ($replies as $index => $reply) {
                $rules["replies.$index"] = ['required', 'array:'.(isset($reply['ask']) ? 'label,ask' : 'label')];
                $rules["replies.$index.label"] = ['required', 'string', 'max:60'];
                if (isset($reply['ask'])) {
                    $rules["replies.$index.ask"] = ['required', 'string', 'max:300'];
                }
            }

            return $rules;
        }

        return [...$rules, ...self::replyRules()];
    }

    /** Có thêm câu được vào bộ câu này không: tình huống có sẵn (không phải phần của câu khác) hoặc tình huống quản trị viên tạo. */
    public static function addable(string $set): bool
    {
        if ($set !== AssistantMessages::set($set)) {
            return false;
        }
        if (AssistantMessages::custom($set)) {
            return AssistantSituation::whereKey((int) substr($set, 7))->exists();
        }

        return isset(AssistantMessages::defaults()[$set]) && ! AssistantMessages::part($set);
    }

    /** @return array<string, list<string>> */
    public static function replyRules(): array
    {
        return [
            'replies' => ['present', 'array', 'max:'.AssistantMessages::MAX_REPLIES],
            'replies.*' => ['required', 'array:label,to,ask,remind,users'],
            'replies.*.label' => ['required', 'string', 'max:60'],
            'replies.*.to' => ['sometimes', 'nullable', 'string', 'max:200'],
            'replies.*.ask' => ['sometimes', 'nullable', 'string', 'max:300'],
            'replies.*.remind' => ['sometimes', 'boolean'],
            'replies.*.users' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $code = $this->code();
            self::checkWords($validator, $code, $this->input('message'), (array) $this->input('replies'));
            if (! AssistantMessages::part($code)) {
                self::checkReplies($validator, $code, (array) $this->input('replies'), $this->current());
            }
        }];
    }

    /** Biến trong lời nói và câu hỏi phải là biến bộ câu này điền được; nhãn nút không dùng biến. */
    public static function checkWords(Validator $validator, string $code, mixed $message, array $replies): void
    {
        $allowed = AssistantMessages::allowed($code);
        $texts = ['message' => $message];
        foreach ($replies as $index => $reply) {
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
    }

    /** Mỗi nút làm đúng một việc, và việc đó bộ câu này cho làm. */
    public static function checkReplies(Validator $validator, string $code, array $replies, array $current): void
    {
        $tokens = AssistantMessages::pathTokens($code);
        foreach (array_values($replies) as $index => $reply) {
            $action = self::action((array) $reply, $current[$index] ?? null);
            if ($action === null) {
                $validator->errors()->add("replies.$index", 'Mỗi nút làm đúng một việc: mở một trang trên sàn hoặc hỏi Passi.');
            } elseif (isset($action['to'])) {
                preg_match_all('/:[a-z_]+/', $action['to'], $found);
                if (! preg_match('#^/(?!/)[^\s\\\\]*$#u', $action['to']) || array_diff($found[0], $tokens) !== []) {
                    $validator->errors()->add("replies.$index", 'Đường dẫn phải là một trang trên sàn, bắt đầu bằng "/"'.($tokens === [] ? '.' : ' (dùng được: '.implode(', ', $tokens).').'));
                }
            } elseif (isset($action['remind']) && ! AssistantMessages::canRemind($code)) {
                $validator->errors()->add("replies.$index", 'Nút "Nhắc tôi" chỉ có ở lời mời về phiên đấu giá.');
            }
        }
    }

    /**
     * Việc một nút làm: cái được gửi, hoặc (khi chỉ gửi chữ) việc của nút cùng chỗ hiện nay. Null khi không rõ hay nhiều hơn một.
     *
     * @return array{to?: string, ask?: string, remind?: true}|null
     */
    public static function action(array $reply, ?array $current): ?array
    {
        $sent = array_filter(['to' => $reply['to'] ?? null, 'ask' => $reply['ask'] ?? null, 'remind' => ($reply['remind'] ?? false) ? true : null], fn (mixed $value): bool => $value !== null && $value !== '');
        if (count($sent) > 1) {
            return null;
        }
        if ($sent !== []) {
            return $sent;
        }
        $kept = array_intersect_key($current ?? [], ['to' => 1, 'remind' => 1]);

        return count($kept) === 1 ? $kept : null;
    }

    /**
     * Các nút như được lưu: nhãn, một việc, và "chỉ người đã đăng nhập" khi có (thứ tự khóa MySQL giữ).
     *
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $replies, array $current): array
    {
        return array_map(function (array $reply, int $index) use ($current): array {
            $action = self::action($reply, $current[$index] ?? null);
            // "Nhắc tôi" needs an account, whatever was ticked.
            $users = isset($action['remind']) || (array_key_exists('users', $reply) ? (bool) $reply['users'] : (bool) ($current[$index]['users'] ?? false));
            $saved = ['label' => $reply['label'], ...$action, ...($users ? ['users' => true] : [])];
            ksort($saved);

            return $saved;
        }, array_values($replies), array_keys(array_values($replies)));
    }

    /** Các nút câu này đang có (rỗng khi thêm câu mới). */
    private function current(): array
    {
        $row = $this->route('template');

        return $row ? (AssistantMessages::line($row->code)['replies'] ?? []) : [];
    }

    public function content(): array
    {
        $data = parent::content();
        unset($data['set']);
        if (AssistantMessages::part($this->code())) {
            // The key order MySQL keeps, so an unchanged text is seen as unchanged.
            $data['replies'] = array_map(function (array $reply): array {
                ksort($reply);

                return $reply;
            }, array_values($data['replies']));

            return $data;
        }

        return [...$data, 'replies' => self::normalize($data['replies'], $this->current()), 'replies_custom' => true];
    }
}
