<?php

use Illuminate\Foundation\Inspiring;
use App\Console\Commands\ProcessSubscriptionExpirations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscription:process-expirations')->dailyAt('00:15');
