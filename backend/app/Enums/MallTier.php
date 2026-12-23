<?php

namespace App\Enums;

/**
 * Hạng gian hàng Mall (gói PRO_SHOP): Đồng, Bạc, Vàng. Quyền lợi tăng dần theo hạng (config marketplace.mall).
 *
 * rank() orders the tiers; listingRank() is how far a tier lifts its shop's listings in the public list (Bạc above
 * ordinary shops and Mall Đồng, Vàng above all).
 */
enum MallTier: string
{
    case BRONZE = 'BRONZE';
    case SILVER = 'SILVER';
    case GOLD = 'GOLD';

    public function rank(): int
    {
        return match ($this) {
            self::BRONZE => 1,
            self::SILVER => 2,
            self::GOLD => 3,
        };
    }

    public static function fromRank(int|string|null $rank): ?self
    {
        return match ((int) $rank) {
            1 => self::BRONZE,
            2 => self::SILVER,
            3 => self::GOLD,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::BRONZE => 'Mall Đồng',
            self::SILVER => 'Mall Bạc',
            self::GOLD => 'Mall Vàng',
        };
    }

    /** Phiên đấu giá miễn phí thêm mỗi tháng, ngoài lượt miễn phí của mọi gian hàng. */
    public function extraAuctions(): int
    {
        return (int) config('marketplace.mall.extra_auctions.'.$this->value, 0);
    }

    /** Mức nâng tin của gian hàng trong danh sách công khai (0: không nâng). */
    public function listingRank(): int
    {
        return (int) config('marketplace.mall.listing_rank.'.$this->value, 0);
    }

    /** SQL: rank() của cột mall_tier (0 khi null), để lấy hạng cao nhất bằng MAX(). */
    public static function rankSql(string $column): string
    {
        return "CASE {$column} WHEN 'GOLD' THEN 3 WHEN 'SILVER' THEN 2 WHEN 'BRONZE' THEN 1 ELSE 0 END";
    }

    /** SQL: listingRank() của cột mall_tier. */
    public static function listingRankSql(string $column): string
    {
        $case = collect(self::cases())->map(fn (self $tier): string => "WHEN '{$tier->value}' THEN ".$tier->listingRank())->implode(' ');

        return "CASE {$column} {$case} ELSE 0 END";
    }
}
