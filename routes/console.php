<?php

use App\Jobs\SyncOnuInventoryJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    Cache::put('ops:scheduler:last_heartbeat', Date::now()->getTimestamp(), 300);
})->name('ops-scheduler-heartbeat')->everyMinute();

Schedule::job(new SyncOnuInventoryJob)->everyTenMinutes()->withoutOverlapping(15);
Schedule::command('telegram:sweep-stuck-messages')->everyMinute()->withoutOverlapping();
