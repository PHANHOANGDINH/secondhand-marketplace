<?php

// Passi's greetings and proactive suggestions. The words are in config/assistant_messages.php. One greeting and
// three invitations a browser session (checked here too), one bubble a page, none while paying, and the 20-second
// product dwell are browser rules: frontend src/composables/useAssistantNudges.js.
return [
    // Invitations the browser may ask for in one browser session (the greeting is not counted).
    'session_limit' => 5,

    // Auctions Passi introduces as "opening soon": those starting within these hours.
    'auction_soon_hours' => 24,
    // "Rẻ hơn x% so với giá trung bình": said from this share below the average of the same category...
    'cheaper_percent' => 5,
    // ...when at least this many other listings are on sale in it.
    'average_min_listings' => 3,
    // An auction someone bid on, follows or looked at gets "sắp kết thúc" this long before it ends.
    'auction_ending_minutes' => 30,
    // "Nhắc tôi": the reminder this long before the auction opens (and another when it opens).
    'auction_reminder_minutes' => 15,
    // A type closed or put off ("Để sau") is not shown again for this long.
    'cooldown_hours' => 24,
    // "Sắp hết": the stock of an item in the cart or just viewed falls to this or fewer (and is not zero).
    'low_stock' => 2,
    // A cart nobody touched for this long is "forgotten".
    'cart_abandoned_hours' => 24,
    // "Đẩy tin": a listing on sale for `days` with fewer than `views` views in that time; one invitation a seller in `rest_days`.
    'service_bump' => ['days' => 7, 'views' => 10, 'rest_days' => 7],
    // At most this many people get one nudge about the same product change or new listing.
    'audience_limit' => 50,
];
