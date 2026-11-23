<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Drive change sync + PM intake alerts — inactive for now
|--------------------------------------------------------------------------
|
| Flow: staff upload → sync indexes + thumbs → email PMs → /intake → AI.
| When ready:
| 1. Set MEDIA_PM_ALERT_EMAILS and MEDIA_PM_ALERTS_ENABLED=true
| 2. Uncomment the schedule below
| 3. Ensure Laravel Cloud Scheduler + managed queue are on
|
| Manual until then:
|   php artisan media:sync-changes
|
| use Illuminate\Support\Facades\Schedule;
|
| Schedule::command('media:sync-changes')
|     ->everyTenMinutes()
|     ->withoutOverlapping()
|     ->onOneServer();
|
*/
