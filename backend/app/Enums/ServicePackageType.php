<?php

namespace App\Enums;

/** Loại dịch vụ tin đăng. */
enum ServicePackageType: string
{
    case BUMP = 'BUMP';
    case PRIORITY = 'PRIORITY';
    case HIGHLIGHT = 'HIGHLIGHT';
    case PRO_SHOP = 'PRO_SHOP';
    case AUCTION = 'AUCTION';

    /** Mua cho một tin đăng (còn lại: cho cả gian hàng). */
    public function forListing(): bool
    {
        return ! in_array($this, [self::PRO_SHOP, self::AUCTION], true);
    }

    /** Lượt mở phiên đấu giá: thanh toán xong thành một lượt (auction_credits), không chạy như dịch vụ tin đăng. */
    public function isAuctionCredit(): bool
    {
        return $this === self::AUCTION;
    }

    public function label(): string
    {
        return match ($this) {
            self::BUMP => 'Đẩy tin',
            self::PRIORITY => 'Tin ưu tiên',
            self::HIGHLIGHT => 'Tin nổi bật',
            self::PRO_SHOP => 'Gian hàng Mall',
            self::AUCTION => 'Lượt mở phiên đấu giá',
        };
    }
}
