<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('leave:apply-emergency-deductions')->daily();
Schedule::command('leave:remind-attachments')->dailyAt('08:00')->timezone(config('leave.schedule_timezone'));
