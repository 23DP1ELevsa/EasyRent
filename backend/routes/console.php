<?php

use App\Models\IdentitatesVerifikacija;
use App\Models\Maksajums;
use App\Models\Rezervacija;
use App\Payments\StripePayments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('reservations:expire', function () {
    $this->info('Expired reservations: '.Rezervacija::expireDue());
})->purpose('Mark unpaid reservations past their payment deadline');

Schedule::command('reservations:expire')->everyMinute();

Schedule::call(fn () => IdentitatesVerifikacija::expireDue())->name('identity:expire')->everyMinute();
Schedule::call(fn () => \App\Models\ParakstisanasSesija::expireDue())->name('signing:expire')->everyMinute();

Artisan::command('payments:reconcile', function (StripePayments $payments) {
    $failures = 0;
    $due = Maksajums::where('is_test', true)->where('sync_after', '<=', now())
        ->orderBy('sync_after')->limit(100)->get();
    foreach ($due as $payment) {
        try {
            $payments->sync($payment);
        } catch (Throwable $error) {
            $this->warn('Retry payment #'.$payment->getKey().' ('.$error::class.')');
            $failures++;
        }
    }

    return $failures ? 1 : 0;
})->purpose('Reconcile Stripe test payments, cancellations and refunds');

Schedule::command('payments:reconcile')->everyMinute()->withoutOverlapping(5);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
