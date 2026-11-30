<?php

// Price negotiation between a buyer and a seller (see PriceOfferService).
return [
    // How long the seller has to answer a new offer before it lapses (nothing is held yet).
    'reply_hours' => (int) env('OFFER_REPLY_HOURS', 48),
    // Once the seller answers, the units are held for the buyer; every answer restarts this clock,
    // and an accepted price stays usable for the same time.
    'hold_hours' => (int) env('OFFER_HOLD_HOURS', 24),
];
