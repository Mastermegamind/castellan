<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily billing reminder to Telegram (bills due within 7 days / overdue).
Schedule::command('billing:remind')->dailyAt('08:00');

// Daily renewals digest to Telegram (TLS certs / domains expiring within 30 days).
Schedule::command('ops:renewals --days=30 --notify')->dailyAt('08:00');
