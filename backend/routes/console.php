<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('zalopay:reconcile --limit=100')->everyMinute()->withoutOverlapping();

Schedule::command('auctions:sync --limit=100')->everyMinute()->withoutOverlapping();

// Mission vouchers are given once the return window of a completed order has passed.
Schedule::command('vouchers:award-missions --limit=200')->everyTenMinutes()->withoutOverlapping();

// What the platform owes each shop is booked per shop order after its return window (selling is free: no commission).
Schedule::command('ledger:settle --limit=200')->everyTenMinutes()->withoutOverlapping();
// The trusted badge follows completed orders, reviews, the shop's age and sanctions.
Schedule::command('shops:refresh-trust')->hourly()->withoutOverlapping();
// Paid listing services: bumps that are due, services that end, stops while a shop is sanctioned.
Schedule::command('services:run --limit=200')->everyMinute()->withoutOverlapping();
// Passi invites a seller to bump a listing few people look at (at most one invitation a week each).
Schedule::command('assistant:services --limit=200')->dailyAt('10:00')->timezone('Asia/Ho_Chi_Minh')->withoutOverlapping();
// Passi offers help with a cart nobody touched for a day (a bubble, never a notification).
Schedule::command('assistant:nudge-carts --limit=200')->hourly()->withoutOverlapping();

// Followers hear about an auction shortly before it starts and before it ends.
Schedule::command('auctions:remind-watchers --limit=500')->everyMinute()->withoutOverlapping();

// "Nhắc tôi": 15 minutes before an auction opens and when it opens; Passi invites people to auctions about to end.
Schedule::command('assistant:auctions --limit=500')->everyMinute()->withoutOverlapping();

// Shop sanctions whose days are over are lifted (the shop is shown again, ranked again; the badge returns at the next trust refresh).
Schedule::command('sanctions:lift --limit=500')->everyFiveMinutes()->withoutOverlapping();

// Price negotiations past their deadline release the units they held (checks never wait for this).
Schedule::command('offers:expire --limit=500')->everyMinute()->withoutOverlapping();
Schedule::command('advisor:index --limit=200')->everyTenMinutes()->withoutOverlapping();
