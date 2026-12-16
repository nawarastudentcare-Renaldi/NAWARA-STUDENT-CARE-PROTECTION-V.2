<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
\nSchedule::command('nawara:process-complaint-retention')->dailyAt('02:00')->withoutOverlapping();\n