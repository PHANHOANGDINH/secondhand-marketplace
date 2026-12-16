<?php

// Platform fee policy. Due day, reminders and the payment QR code stay in config/commission.php.
return [
    // Fee on each shop's real revenue (items − the shop's own voucher − refunded returns).
    'platform_fee_rate' => env('PLATFORM_FEE_RATE', env('PLATFORM_COMMISSION_RATE', '0.03')),
    // Progressive: the part of a shop's monthly revenue (orders settled that month, Vietnam time) up to this amount
    // pays no fee; only the part above it pays the rate.
    'fee_free_monthly_threshold' => env('FEE_FREE_MONTHLY_THRESHOLD', '2000000'),
    // Orders completed within this many months of the shop opening pay no fee.
    'fee_new_shop_free_months' => (int) env('FEE_NEW_SHOP_FREE_MONTHS', 3),
    // Days after the due day: remind, block new listings, hide the shop, suspend it (it can still appeal).
    'fee_overdue_steps' => env('FEE_OVERDUE_STEPS', '0,7,15,30'),
    // "Gian hàng uy tín": every fee period of the last N due dates paid on time (periods without a fee count).
    'trusted_shop_periods' => (int) env('TRUSTED_SHOP_PERIODS', 2),
];
