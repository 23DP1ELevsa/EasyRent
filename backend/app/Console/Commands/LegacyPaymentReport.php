<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LegacyPaymentReport extends Command
{
    protected $signature = 'payments:legacy-report';

    protected $description = 'Read-only review of legacy balances, ledger discrepancies and unresolved payments';

    public function handle(): int
    {
        $hasLedger = Schema::hasTable('wallet_entries');
        $hasBalance = Schema::hasColumn('klients', 'balance_cents');
        if ($hasLedger && $hasBalance) {
            $ledger = DB::table('wallet_entries')->selectRaw('klients_id, SUM(amount_cents) AS net')->groupBy('klients_id');
            $rows = DB::table('klients as c')->leftJoinSub($ledger, 'l', 'l.klients_id', '=', 'c.klients_id')
                ->whereRaw('c.balance_cents <> 0 OR COALESCE(l.net, 0) <> c.balance_cents')
                ->selectRaw('c.klients_id, c.balance_cents, COALESCE(l.net, 0) AS net')->get();
            $this->info('Balances or discrepancies: '.$rows->count());
            $this->table(['Client', 'Balance (cents)', 'Ledger (cents)'], $rows->map(fn ($row) => (array) $row));
        } elseif ($hasBalance) {
            $this->warn('Legacy ledger is absent. Showing balances without reconciliation.');
            $rows = DB::table('klients')->where('balance_cents', '<>', 0)->get(['klients_id', 'balance_cents']);
            $this->info('Balances without ledger: '.$rows->count());
            $this->table(['Client', 'Balance (cents)'], $rows->map(fn ($row) => (array) $row));
        } elseif ($hasLedger) {
            $this->warn('Balance column is absent. Showing ledger totals without reconciliation.');
            $rows = DB::table('wallet_entries')->selectRaw('klients_id, SUM(amount_cents) AS net')
                ->groupBy('klients_id')->havingRaw('SUM(amount_cents) <> 0')->get();
            $this->info('Ledger totals without balances: '.$rows->count());
            $this->table(['Client', 'Ledger (cents)'], $rows->map(fn ($row) => (array) $row));
        } else {
            $this->warn('Legacy ledger and balance column are absent in this schema.');
        }

        $duplicates = DB::table('maksajums')->selectRaw('rezervacija_id, COUNT(*) AS payments')
            ->groupBy('rezervacija_id')->havingRaw('COUNT(*) > 1')->get();
        $this->info('Duplicate payment groups: '.$duplicates->count());
        if ($duplicates->isNotEmpty()) {
            $this->table(['Booking', 'Payments'], $duplicates->map(fn ($row) => (array) $row));
        }

        $payments = DB::table('maksajums as m')->join('rezervacija as r', 'r.rezervacija_id', '=', 'm.rezervacija_id')
            ->when(Schema::hasColumn('maksajums', 'is_test'), fn ($q) => $q->whereNull('m.is_test'))
            ->where(fn ($q) => $q->where('m.statuss', 'gaida')
                ->orWhere(fn ($q) => $q->where('m.statuss', 'apstiprinats')->where('r.apmaksas_statuss', '<>', 'apmaksata')))
            ->get(['m.maksajums_id', 'm.rezervacija_id', 'r.klients_id', 'm.summa', 'm.statuss']);
        $this->info('Payments requiring review: '.$payments->count());
        $this->table(['Payment', 'Booking', 'Client', 'EUR', 'State'], $payments->map(fn ($row) => (array) $row));

        return self::SUCCESS;
    }
}
