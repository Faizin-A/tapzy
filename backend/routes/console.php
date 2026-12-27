<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscription:process-expirations')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('tts:prune-cache')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('nfc:prune-expired-activation-code-ciphertexts')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
