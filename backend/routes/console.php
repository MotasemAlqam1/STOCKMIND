<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::useCache('database');
Schedule::call(static fn () => Artisan::call('inventory-intelligence:alerts') === 0)
    ->name('inventory-intelligence:alerts')->hourly()->timezone('UTC')->withoutOverlapping(60);
