<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatically refresh DinarLive USD-to-IQD exchange rate every hour
Schedule::command('exchange-rates:refresh')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();
