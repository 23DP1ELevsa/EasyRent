<?php

namespace App\Console\Commands;

use App\Support\RentalPricing;
use App\Support\Wallet;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

class CreditWallet extends Command
{
    protected $signature = 'wallet:credit {client : klients_id} {eur} {reference}';

    protected $description = 'Record a verified wallet deposit using a unique accounting reference';

    public function handle(): int
    {
        $id = (string) $this->argument('client');
        if (! ctype_digit($id) || (int) $id <= 0) {
            return self::INVALID;
        }

        try {
            $cents = RentalPricing::cents($this->argument('eur'));
            if (! $this->confirm("Credit client #$id with ".RentalPricing::euros($cents).' EUR?')) {
                return self::FAILURE;
            }
            Wallet::credit((int) $id, $cents, $this->argument('reference'));
        } catch (UniqueConstraintViolationException) {
            $this->error('This credit reference has already been used.');

            return self::FAILURE;
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        return self::SUCCESS;
    }
}
