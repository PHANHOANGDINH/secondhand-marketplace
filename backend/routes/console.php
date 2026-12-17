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

// Platform commission is settled per shop order after its return window.
Schedule::command('ledger:settle --limit=200')->everyTenMinutes()->withoutOverlapping();
// Shops reaching the monthly threshold become official (fee + deposit). The fee is due by the 10th of the next month:
// offset against the deposit, then unpaid ZaloPay money on the 10th, reminders from the 7th, then the overdue steps
// (lower visibility, ZaloPay only; never a lock), overdue deposits, closed shops' refunds and the trusted badge.
Schedule::command('fees:enforce --limit=500')->hourly()->withoutOverlapping();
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
