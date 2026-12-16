<?php

// Platform commission on each shop's real revenue (items minus the shop's own voucher, minus refunded returns).
// Platform vouchers are paid by the platform: it makes up the discount to the shop. Settled per shop order once
// its return window has passed; the rate in force at settlement is stored on the ledger row.
// The rate, the monthly fee-free threshold, the new-shop exemption and the overdue steps: config/marketplace.php.
return [
    // ZaloPay orders: the fee is taken out of the money the platform holds. COD orders: the fee is owed; the fee of
    // the orders settled in a month is due by this day of the next month (Vietnam time), when it is first offset
    // against ZaloPay money not yet paid out. Reminders start on the remind day.
    'due_day' => (int) env('PLATFORM_FEE_DUE_DAY', 10),
    'remind_day' => (int) env('PLATFORM_FEE_REMIND_DAY', 7),
    // The platform's bank QR code for paying the fee, a file on the private (local) disk; not in the repository.
    'qr_path' => env('PLATFORM_FEE_QR_PATH', 'platform/fee-qr.png'),
    // Sellers write this and their shop number in the transfer content, so the payment can be matched.
    'transfer_prefix' => env('PLATFORM_FEE_TRANSFER_PREFIX', 'PASSDI PHI'),
    'receipt_max_kilobytes' => 5120,
];
