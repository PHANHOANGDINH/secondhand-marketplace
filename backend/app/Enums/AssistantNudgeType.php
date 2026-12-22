<?php

namespace App\Enums;

/** Loại gợi ý chủ động của Passi: lời chào, loại do trình duyệt xin theo luật đơn giản, còn lại do máy chủ đẩy. */
enum AssistantNudgeType: string
{
    case PRODUCT_DWELL = 'product_dwell';
    case SEARCH_EMPTY = 'search_empty';
    case PRICE_HINT = 'price_hint';
    case OUTBID = 'outbid';
    case PRICE_DROP = 'price_drop';
    case LOW_STOCK = 'low_stock';
    case CART_ABANDONED = 'cart_abandoned';
    case NEW_IN_CATEGORY = 'new_in_category';
    case GREET_NEW = 'greet_new';
    case GREET_RETURN = 'greet_return';
    case GREET_OFFERS = 'greet_offers';
    case GREET_AUCTIONS = 'greet_auctions';
    case AUCTION_UPCOMING = 'auction_upcoming';
    case AUCTION_ENDING = 'auction_ending';
    case AUCTION_REMINDER = 'auction_reminder';
    case AUCTION_OPENED = 'auction_opened';
    case CART_COMBINE = 'cart_combine';
    case AUCTION_SPOTLIGHT = 'auction_spotlight';
    case SERVICE_BUMP = 'service_bump';
    case PRODUCT_SPOTLIGHT = 'product_spotlight';
    // A situation an administrator created (AssistantSituation): its own page, wait, audience and dates.
    case CUSTOM = 'custom';

    /** @return list<self> the types the browser may ask for (simple rules, no Gemini) */
    public static function client(): array
    {
        return [self::PRODUCT_DWELL, self::SEARCH_EMPTY, self::PRICE_HINT, self::AUCTION_UPCOMING, self::CART_COMBINE, self::AUCTION_SPOTLIGHT, self::PRODUCT_SPOTLIGHT, self::CUSTOM];
    }

    /** @return list<self> what a visitor who is not signed in may be shown */
    public static function forGuests(): array
    {
        return [self::PRODUCT_DWELL, self::SEARCH_EMPTY, self::AUCTION_UPCOMING, self::AUCTION_SPOTLIGHT, self::PRODUCT_SPOTLIGHT, self::CUSTOM, ...self::greetings()];
    }

    /** @return list<self> the greeting when a visit starts (one a browser session) */
    public static function greetings(): array
    {
        return [self::GREET_NEW, self::GREET_RETURN, self::GREET_OFFERS, self::GREET_AUCTIONS];
    }

    /** Lời nhắc người dùng tự bấm "Nhắc tôi": luôn gửi, không tính vào giới hạn và thời gian nghỉ. */
    public function asked(): bool
    {
        return in_array($this, [self::AUCTION_REMINDER, self::AUCTION_OPENED], true);
    }
}
