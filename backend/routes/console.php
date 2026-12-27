<?php

use App\Models\IdentitatesVerifikacija;
use App\Claims\RentalNotices;
use App\Claims\RentalReminders;
use App\Models\Maksajums;
use App\Models\Rezervacija;
use App\Payments\StripePayments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('reservations:expire', function () {
    $this->info('Expired reservations: '.Rezervacija::expireDue());
})->purpose('Mark unpaid reservations past their payment deadline');

Schedule::call(fn () => Rezervacija::expireDue())->name('reservations:expire')->everyMinute();

Artisan::command('rentals:notify', function () {
    RentalReminders::run();
    RentalNotices::overdue();
    RentalNotices::deliver();
})->purpose('Schedule rental reminders, escalate cancellations and deliver rental notices');

Schedule::command('rentals:notify')->everyMinute()->withoutOverlapping(5);

Schedule::call(fn () => IdentitatesVerifikacija::expireDue())->name('identity:expire')->everyMinute();
Schedule::call(fn () => \App\Models\ParakstisanasSesija::expireDue())->name('signing:expire')->everyMinute();
Schedule::call(fn () => \App\Support\VehicleViews::prune())->name('vehicle-views:prune')->hourly();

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
