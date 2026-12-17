<?php

// Listings go live without review; the community flags problems and admins act on them.
return [
    // Distinct users with an open report on one live listing before it is hidden for admin review.
    'auto_hide_reports' => (int) env('MODERATION_AUTO_HIDE_REPORTS', 3),

    // After an appeal to reopen a suspended shop is rejected, the owner waits this long before asking again.
    'shop_appeal_cooldown_hours' => (int) env('SHOP_APPEAL_COOLDOWN_HOURS', 24),

    // Reports one user may send in a calendar day (Vietnam time).
    'reports_per_day' => (int) env('MODERATION_REPORTS_PER_DAY', 5),

    // A user whose reports were dismissed this many times within the window may not report until one ages out.
    'false_reports_limit' => (int) env('MODERATION_FALSE_REPORTS_LIMIT', 3),
    'false_reports_days' => (int) env('MODERATION_FALSE_REPORTS_DAYS', 30),

    // Photos attached to one report (private disk), and the size of each.
    'report_max_images' => 4,
    'report_image_max_kilobytes' => 5120,
];
