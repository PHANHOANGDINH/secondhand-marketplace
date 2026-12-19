<?php

// Platform fee policy: two tiers and a prepaid deposit for official shops (ShopDepositService). A shop never owes
// the fee: each settled order's fee is taken from its deposit at once.
return [
    // Fee on each official shop's real revenue (items − the shop's own voucher − refunded returns).
    'platform_fee_rate' => env('PLATFORM_FEE_RATE', env('PLATFORM_COMMISSION_RATE', '0.03')),
    // A personal seller pays no fee and no deposit. Once the revenue of the orders completed in one month (Vietnam
    // time) reaches this amount the shop becomes official: the fee applies to the orders completed after that.
    // Danh mục "Khác": món không thuộc danh mục nào; người bán ghi tên danh mục mong muốn, quản trị viên xếp lại.
    'other_category_slug' => 'khac',
    'official_shop_revenue_threshold' => env('OFFICIAL_SHOP_REVENUE_THRESHOLD', '2000000'),
    // An official shop pays this deposit through ZaloPay within the grace days; the fee of every settled order is
    // taken from it. Below the low mark the platform tops it back up to this amount from the ZaloPay money it still
    // holds for the shop; if that is not enough the seller tops it up within the grace days, or the shop takes no new
    // orders until it does (never locked).
    'shop_deposit_min' => env('SHOP_DEPOSIT_MIN', '200000'),
    'shop_deposit_low' => env('SHOP_DEPOSIT_LOW', '50000'),
    'shop_deposit_grace_days' => (int) env('SHOP_DEPOSIT_GRACE_DAYS', 7),
    // A closed shop's deposit is held this many days, then what is left is refunded.
    'shop_deposit_refund_hold_days' => (int) env('SHOP_DEPOSIT_REFUND_HOLD_DAYS', 15),
    // "Gian hàng uy tín": open for at least this many months, none of them with a deposit top-up gone overdue.
    'trusted_shop_periods' => (int) env('TRUSTED_SHOP_PERIODS', 3),
];
