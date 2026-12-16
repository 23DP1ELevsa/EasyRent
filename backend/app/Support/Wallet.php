<?php

namespace App\Support;

use App\Models\Klients;
use App\Models\Maksajums;
use App\Models\Persona;
use Illuminate\Support\Facades\DB;

final class Wallet
{
    // Called inside the reservation transaction, after locking both accounts.
    public static function debit(int $clientId, Maksajums $payment): void
    {
        $client = Klients::lockForUpdate()->findOrFail($clientId);
        $amount = RentalPricing::cents($payment->summa);
        abort_if($client->balance_cents < $amount, 409, __('rental.insufficient'));
        self::record($client, -$amount, 'payment:'.$payment->getKey(), $payment->getKey());
    }

    public static function credit(int $clientId, int $cents, string $reference): void
    {
        if ($cents <= 0 || ! preg_match('/^[A-Za-z0-9._-]{1,90}$/D', $reference)) {
            throw new \InvalidArgumentException('Invalid amount or credit reference.');
        }
        DB::transaction(function () use ($clientId, $cents, $reference) {
            Persona::lockActiveAccounts(Klients::findOrFail($clientId)->persona_id);
            $client = Klients::lockForUpdate()->findOrFail($clientId);
            self::record($client, $cents, 'credit:'.$reference);
        }, 3);
    }

    private static function record(Klients $client, int $cents, string $reference, ?int $paymentId = null): void
    {
        DB::table('wallet_entries')->insert([
            'klients_id' => $client->getKey(),
            'maksajums_id' => $paymentId,
            'amount_cents' => $cents,
            'reference' => $reference,
        ]);
        $client->balance_cents += $cents;
        $client->saveOrFail();
    }
}
