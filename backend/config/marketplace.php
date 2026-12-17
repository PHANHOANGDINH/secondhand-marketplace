<?php

// Platform fee policy: two tiers, a deposit for official shops, the overdue steps. Due day, reminders and the
// payment QR code stay in config/commission.php.
return [
    // Fee on each official shop's real revenue (items − the shop's own voucher − refunded returns).
    'platform_fee_rate' => env('PLATFORM_FEE_RATE', env('PLATFORM_COMMISSION_RATE', '0.03')),
    // A personal seller pays no fee and no deposit. Once the revenue of the orders completed in one month (Vietnam
    // time) reaches this amount the shop becomes official: the fee applies to the orders completed after that.
    'official_shop_revenue_threshold' => env('OFFICIAL_SHOP_REVENUE_THRESHOLD', '2000000'),
    // An official shop keeps at least this deposit, paid through ZaloPay within the grace days (also after an
    // offset leaves it short); past them it may sell only through ZaloPay (never locked).
    'shop_deposit_min' => env('SHOP_DEPOSIT_MIN', '200000'),
    'shop_deposit_grace_days' => (int) env('SHOP_DEPOSIT_GRACE_DAYS', 7),
    // A closed shop's deposit is held this many days, then refunded less the fee still owed.
    'shop_deposit_refund_hold_days' => (int) env('SHOP_DEPOSIT_REFUND_HOLD_DAYS', 15),
    // Orders completed within this many months of the shop becoming official pay no fee.
    'fee_new_shop_free_months' => (int) env('FEE_NEW_SHOP_FREE_MONTHS', 3),
    // Days after the due day: remind; lower visibility and lose the trusted badge; sell only through ZaloPay.
    // An unpaid fee never locks the shop.
    'fee_overdue_steps' => env('FEE_OVERDUE_STEPS', '0,7,15'),
    // "Gian hàng uy tín": every fee period of the last N due dates paid on time (periods without a fee count).
    'trusted_shop_periods' => (int) env('TRUSTED_SHOP_PERIODS', 2),
];
