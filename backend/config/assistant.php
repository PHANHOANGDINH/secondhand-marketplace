<?php

// Passi's proactive suggestions. The per-visit limits (2 a visit, 1 a page) and the 20-second product dwell are
// browser rules: frontend src/composables/useAssistantNudges.js.
return [
    // A type closed or put off ("Để sau") is not shown again for this long.
    'cooldown_hours' => 24,
    // "Sắp hết": the stock of an item in the cart or just viewed falls to this or fewer (and is not zero).
    'low_stock' => 2,
    // A cart nobody touched for this long is "forgotten".
    'cart_abandoned_hours' => 24,
    // Warn a shop when its revenue this month reaches this share of the fee-free threshold.
    'fee_threshold_warning' => '0.8',
    // At most this many people get one nudge about the same product change or new listing.
    'audience_limit' => 50,
];
