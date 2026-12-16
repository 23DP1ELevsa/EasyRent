<?php

use App\Models\Rezervacija;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('reservations:expire', function () {
    $this->info('Expired reservations: '.Rezervacija::expireDue());
})->purpose('Mark unpaid reservations past their payment deadline');

Schedule::command('reservations:expire')->everyMinute();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
