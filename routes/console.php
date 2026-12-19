<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('financly:run-recurring')
    ->dailyAt('05:00')
    ->timezone(config('financly.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('financly:embed-transactions')
    ->dailyAt('04:00')
    ->timezone(config('financly.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('financly:sync-exchange-rates')
    ->everyThreeHours()
    ->timezone(config('financly.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
