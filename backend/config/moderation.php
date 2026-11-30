<?php

// Listings go live without review; the community flags problems and admins act on them.
return [
    // Distinct users with an open report on one live listing before it is hidden for admin review.
    'auto_hide_reports' => (int) env('MODERATION_AUTO_HIDE_REPORTS', 3),

    // After an appeal to reopen a suspended shop is rejected, the owner waits this long before asking again.
    'shop_appeal_cooldown_hours' => (int) env('SHOP_APPEAL_COOLDOWN_HOURS', 24),
];
