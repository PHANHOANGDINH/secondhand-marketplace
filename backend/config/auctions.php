<?php

return [
    'checkout_reminder_minutes' => (int) env('AUCTION_CHECKOUT_REMINDER_MINUTES', 60),
    'winner_checkout_hours' => (int) env('AUCTION_WINNER_CHECKOUT_HOURS', 24),
    // Soft close: a bid in the last N seconds moves the end to N seconds after that bid (0 turns it off).
    'anti_snipe_seconds' => (int) env('AUCTION_ANTI_SNIPE_SECONDS', 60),
    // Watchers are reminded this many minutes before the start and before the end.
    'watch_start_reminder_minutes' => (int) env('AUCTION_WATCH_START_MINUTES', 15),
    'watch_end_reminder_minutes' => (int) env('AUCTION_WATCH_END_MINUTES', 10),
];
