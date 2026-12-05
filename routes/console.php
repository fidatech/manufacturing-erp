<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// On the 1st of every month, last month's profit is added to the shareholders' accounts.
// The server needs one cron line:  * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
// every night: shares each ended month once, so a missed 1st of the month is caught up the next night
\Illuminate\Support\Facades\Schedule::command('profit:distribute')->dailyAt('01:00')->timezone('Asia/Kabul')->withoutOverlapping();

// the public demo goes back to its demo data every night (only where DEMO_MODE=true)
if (config('demo.enabled')) {
    \Illuminate\Support\Facades\Schedule::command('demo:reset')->dailyAt(config('demo.reset_at'))->timezone(config('demo.timezone'))->withoutOverlapping();
}
