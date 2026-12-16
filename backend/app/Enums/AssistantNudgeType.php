<?php

namespace App\Enums;

/** Loại gợi ý chủ động của Passi: ba loại do trình duyệt kích hoạt, còn lại do máy chủ. */
enum AssistantNudgeType: string
{
    case PRODUCT_DWELL = 'product_dwell';
    case SEARCH_EMPTY = 'search_empty';
    case PRICE_HINT = 'price_hint';
    case OUTBID = 'outbid';
    case PRICE_DROP = 'price_drop';
    case LOW_STOCK = 'low_stock';
    case CART_ABANDONED = 'cart_abandoned';
    case FEE_DUE = 'fee_due';
    case FEE_THRESHOLD = 'fee_threshold';
    case NEW_IN_CATEGORY = 'new_in_category';

    /** @return list<self> the types the browser may ask for (simple rules, no Gemini) */
    public static function client(): array
    {
        return [self::PRODUCT_DWELL, self::SEARCH_EMPTY, self::PRICE_HINT];
    }
}
