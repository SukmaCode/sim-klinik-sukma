<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payments:sync-cloud')->everyMinute()->withoutOverlapping();
Schedule::command('integrations:dispatch-outbox')->everyMinute()->withoutOverlapping();
Schedule::command('backup:run --type=database --verify')->hourly()->withoutOverlapping();
Schedule::command('backup:run --type=full --verify')->dailyAt('02:00')->withoutOverlapping();
