<?php

namespace App\Console\Commands;

use App\Services\LedgerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * php artisan ledger:recalculate          -> only shows the differences
 * php artisan ledger:recalculate --fix    -> also saves the corrected balances
 */
class RecalculateBalances extends Command
{
    protected $signature = 'ledger:recalculate {--fix : Save the corrected balances}';

    protected $description = 'Check every client and bank balance against opening balance + transactions';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');
        $rows = [];

        DB::beginTransaction();

        foreach (DB::table('client_creations')->get(['id', 'client_name']) as $c) {
            $before = (float) DB::table('client_balances')->where('client_id', $c->id)->value('balance');
            $after = (float) LedgerService::recalcClient($c->id);
            if (abs($before - $after) > 0.004) {
                $rows[] = ['Client', $c->client_name, number_format($before, 2), number_format($after, 2)];
            }
        }

        foreach (DB::table('bank_accounts')->get(['id', 'account_name']) as $a) {
            $before = (float) DB::table('bank_balances')->where('bank_account_id', $a->id)->value('balance');
            $after = (float) LedgerService::recalcBank($a->id);
            if (abs($before - $after) > 0.004) {
                $rows[] = ['Bank', $a->account_name, number_format($before, 2), number_format($after, 2)];
            }
        }

        $fix ? DB::commit() : DB::rollBack();

        if (!$rows) {
            $this->info('All balances match. No differences found.');
            return self::SUCCESS;
        }

        $this->table(['Type', 'Name', 'Saved balance', 'Correct balance'], $rows);
        $this->line($fix
            ? count($rows).' balance(s) corrected and saved.'
            : count($rows).' difference(s) found. To fix, run: php artisan ledger:recalculate --fix');

        return self::SUCCESS;
    }
}
