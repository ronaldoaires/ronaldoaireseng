<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('accounts:purge')->dailyAt('03:00');

// YouTube has no comment webhook, so new comments are read every few minutes.
Schedule::command('youtube:check-comments')->everyFiveMinutes()->withoutOverlapping(10);

// E-mail notices to customers, a small batch at a time (config/mailing.php).
Schedule::command('mailings:send')->everyMinute()->withoutOverlapping(5);

// Comment inbox of the admin: Instagram also arrives by webhook, this catches whatever was missed.
Schedule::command('comments:sync')->everyTenMinutes()->withoutOverlapping(15);
