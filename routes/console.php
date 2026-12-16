<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('nawara:process-complaint-retention')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('nawara:archive-expired-alumni')->dailyAt('02:30')->withoutOverlapping();
