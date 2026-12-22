<?php

namespace App\Services;

use App\Enums\AssistantNudgeType;
use App\Models\AssistantSwitch;
use App\Models\AssistantTemplate;
use Illuminate\Support\Facades\Cache;

/**
 * Câu chữ của Passi: mẫu trong CSDL do quản trị viên sửa, và công tắc của từng loại lời mời.
 *
 * A situation (a set such as "greet_new" or "product_dwell.live") has its first line in database/content/assistant_messages.php
 * and in assistant_templates; administrators may add lines ("greet_new#2"), turn lines on and off, and change the quick
 * replies (at most three: open a page of the site, ask Passi, or "Nhắc tôi" where the first line has it). When a set has
 * several lines on, each invitation says one of them, picked from the invitation's id. A row whose replies are not
 * replies_custom stores their words only, and what each reply does comes from the file. Situations administrators create
 * are "custom_{id}" (AssistantSituation). The pieces of other sentences (PARTS) keep one line and their replies.
 * Words carry named placeholders such as {tên} or {n}; only the ones the set knows may be used. Read from the cache,
 * cleared on save.
 */
class AssistantMessages
{
    public const CACHE = 'content.assistant';

    /** Pieces said inside other sentences: one line each, words only. */
    public const PARTS = ['hello', 'price_note', 'auction_line'];

    /** What a situation an administrator created may fill in. */
    public const CUSTOM_PLACEHOLDERS = ['{khách}', '{lời chào}'];

    public const MAX_REPLIES = 3;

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

    /** @return list<string> the placeholders a line may use (those of its set) */
    public static function allowed(string $code): array
    {
        if (self::custom($code)) {
            return self::CUSTOM_PLACEHOLDERS;
        }
        $set = self::defaults()[self::set($code)];

        return self::placeholders($set['message'].' '.implode(' ', array_column($set['replies'], 'ask')));
    }

    /** Mã bộ câu chứa một câu: "greet_new#2" thuộc "greet_new". */
    public static function set(string $code): string
    {
        return explode('#', $code, 2)[0];
    }

    /** Câu thuộc tình huống quản trị viên tạo. */
    public static function custom(string $code): bool
    {
        return (bool) preg_match('/^custom_\d+$/', self::set($code));
    }

    /** Câu là một phần của câu khác (lời chào theo buổi, câu so giá, câu giới thiệu phiên): không thêm câu, không đổi nút. */
    public static function part(string $code): bool
    {
        return in_array(explode('.', self::set($code))[0], self::PARTS, true);
    }

    /** @return list<string> what the pages a reply opens may carry, such as ":slug" (those of the set's first line) */
    public static function pathTokens(string $code): array
    {
        $set = self::defaults()[self::set($code)] ?? ['replies' => []];
        preg_match_all('/:[a-z_]+/', implode(' ', array_column($set['replies'], 'to')), $found);

        return array_values(array_unique($found[0]));
    }

    /** Bộ câu có nút "Nhắc tôi" (phiên đấu giá) không. */
    public static function canRemind(string $code): bool
    {
        return in_array(true, array_column((self::defaults()[self::set($code)] ?? ['replies' => []])['replies'], 'remind'), true);
    }

    /** @return list<string> */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{[^{}]*\}/u', $text, $found);

        return array_values(array_unique($found[0]));
    }

    /**
     * Một câu của bộ câu, với câu chữ đang dùng.
     *
     * Without $seed: the set's first line. With it: one of the set's lines that are on ($seed modulo their number), the
     * first line when none is on.
     */
    public static function get(string $code, ?int $seed = null): ?array
    {
        if ($seed !== null) {
            $stored = self::stored()['templates'];
            $lines = array_values(array_filter(array_keys($stored), fn (string $line): bool => self::set($line) === $code && ($stored[$line]['enabled'] ?? true)));
            if ($lines !== []) {
                $code = $lines[$seed % count($lines)];
            }
        }

        return self::line($code);
    }

    /** Một câu theo mã của nó. */
    public static function line(string $code): ?array
    {
        $set = self::defaults()[self::set($code)] ?? null;
        $words = self::stored()['templates'][$code] ?? null;
        if ($words === null) {
            return isset(self::defaults()[$code]) ? $set : null;
        }
        if ($words['custom'] ?? false) {
            return ['message' => $words['message'], 'replies' => $words['replies']];
        }
        if ($set === null) {
            return null;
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
            'templates' => AssistantTemplate::orderBy('id')->get()->mapWithKeys(fn (AssistantTemplate $row): array => [$row->code => ['message' => $row->message, 'replies' => $row->replies,
                'enabled' => $row->is_enabled, 'custom' => $row->replies_custom]])->all(),
            'off' => AssistantSwitch::where('is_enabled', false)->pluck('type')->all(),
        ]);
    }
}
