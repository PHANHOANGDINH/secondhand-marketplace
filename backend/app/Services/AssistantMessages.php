<?php

namespace App\Services;

use App\Enums\AssistantNudgeType;
use App\Models\AssistantSwitch;
use App\Models\AssistantTemplate;
use Illuminate\Support\Facades\Cache;

/**
 * Câu chữ của Passi: mẫu trong CSDL do quản trị viên sửa, và công tắc của từng loại lời mời.
 *
 * What a sentence set is made of (which quick replies, what each opens) comes from database/content/assistant_messages.php
 * and is not editable; its words (message, reply labels, questions) come from assistant_templates. Words carry named
 * placeholders such as {tên} or {n}; only the ones the set knows may be used. Read from the cache, cleared on save.
 */
class AssistantMessages
{
    public const CACHE = 'content.assistant';

    /** Payload key => the placeholder an administrator writes. */
    public const PLACEHOLDERS = [
        'name' => '{tên}', 'count' => '{n}', 'price' => '{giá}', 'user' => '{khách}', 'time' => '{giờ}', 'hello' => '{lời chào}', 'old_price' => '{giá cũ}', 'low' => '{giá thấp}', 'high' => '{giá cao}',
        'percent' => '{phần trăm}', 'stock' => '{còn lại}', 'category' => '{danh mục}', 'shop' => '{gian hàng}', 'vouchers' => '{số mã}', 'keyword' => '{từ khóa}', 'names' => '{các món}', 'note' => '{nhận xét}',
        'views' => '{lượt xem}', 'days' => '{số ngày}', 'spot_count' => '{số phiên}', 'spot_name' => '{tên phiên}', 'spot_time' => '{giờ phiên}', 'spot_price' => '{giá phiên}',
    ];

    /** @return array<string, array{message: string, replies: list<array<string, mixed>>}> the sets as first written */
    public static function defaults(): array
    {
        static $sets = null;

        return $sets ??= require database_path('content/assistant_messages.php');
    }

    /** Phần chữ của các câu trả lời nhanh (nhãn và câu hỏi). */
    public static function editable(array $replies): array
    {
        return array_map(fn (array $reply): array => array_intersect_key($reply, ['label' => 1, 'ask' => 1]), $replies);
    }

    /** @return list<string> the placeholders a set may use */
    public static function allowed(string $code): array
    {
        $set = self::defaults()[$code];

        return self::placeholders($set['message'].' '.implode(' ', array_column($set['replies'], 'ask')));
    }

    /** @return list<string> */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{[^{}]*\}/u', $text, $found);

        return array_values(array_unique($found[0]));
    }

    /** Một bộ câu, với câu chữ đang dùng. */
    public static function get(string $code): ?array
    {
        $set = self::defaults()[$code] ?? null;
        $words = self::stored()['templates'][$code] ?? null;
        if ($set === null || $words === null) {
            return $set;
        }

        return ['message' => $words['message'], 'replies' => array_map(fn (array $reply, int $index): array => [...$reply, ...array_intersect_key($words['replies'][$index] ?? [], $reply)], $set['replies'], array_keys($set['replies']))];
    }

    /** Loại lời mời này đang bật không. Lời nhắc do người dùng bấm "Nhắc tôi" luôn bật. */
    public static function enabled(AssistantNudgeType $type): bool
    {
        return $type->asked() || ! in_array($type->value, self::stored()['off'], true);
    }

    private static function stored(): array
    {
        return Cache::rememberForever(self::CACHE, fn (): array => [
            'templates' => AssistantTemplate::get()->mapWithKeys(fn (AssistantTemplate $row): array => [$row->code => ['message' => $row->message, 'replies' => $row->replies]])->all(),
            'off' => AssistantSwitch::where('is_enabled', false)->pluck('type')->all(),
        ]);
    }
}
