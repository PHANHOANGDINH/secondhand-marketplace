<?php

// Returns after delivery. Amounts are DECIMAL strings (BCMath); the server always computes the fee and refund.
return [
    // A request is accepted until this many days after the shop order became COMPLETED (delivered).
    'window_days' => (int) env('RETURN_WINDOW_DAYS', 3),

    // The seller answers within this many hours; after that the buyer may take it to an administrator.
    'response_hours' => (int) env('RETURN_RESPONSE_HOURS', 48),

    // Fee when the buyer is at fault (changed mind / other): rate of the paid amount, clamped to [min, max],
    // never above the paid amount. Waived when the seller is at fault.
    'fee_rate' => env('RETURN_FEE_RATE', '0.10'),
    'fee_min' => env('RETURN_FEE_MIN', '15000.00'),
    'fee_max' => env('RETURN_FEE_MAX', '50000.00'),

    'max_images' => 5,
    'image_max_kilobytes' => 5120,
];
