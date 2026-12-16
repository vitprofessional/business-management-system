<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Step 2: balance = opening + transactions, always rebuilt. */
class Step2LedgerTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
    }

    private function client(float $opening = 0): int
    {
        $this->post('/save-client', ['fullName' => 'C'.uniqid(), 'clientOpBalance' => $opening, 'registerDate' => '2026-12-01']);
        return (int) DB::table('client_creations')->orderByDesc('id')->value('id');
    }

    private function bal(int $clientId): float
    {
        return (float) DB::table('client_balances')->where('client_id', $clientId)->value('balance');
    }

    public function test_client_balance_follows_opening_plus_transactions(): void
    {
        $c = $this->client(1000);
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 500, 'date' => '2026-12-02']);
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Debit', 'amount' => 200, 'date' => '2026-12-03']);
        $this->assertEquals(1300, $this->bal($c));

        $txn = DB::table('transactions')->where('type', 'Debit')->value('id');
        $this->post('/save-transaction', ['itemId' => $txn, 'clientId' => $c, 'type' => 'Debit', 'amount' => 300, 'date' => '2026-12-03']);
        $this->assertEquals(1200, $this->bal($c));
        $this->assertEquals(1200, (float) DB::table('transactions')->where('id', $txn)->value('txnBalance'));

        $this->delete('/delete-transaction/'.$txn);
        $this->assertEquals(1500, $this->bal($c));
    }

    public function test_editing_client_changes_opening_not_wipes_history(): void
    {
        $c = $this->client(1000);
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 500, 'date' => '2026-12-02']);

        $this->post('/update-client', ['itemId' => $c, 'fullName' => 'Renamed', 'clientOpBalance' => 2000, 'registerDate' => '2026-12-01']);

        $this->assertEquals(2000, (float) DB::table('client_creations')->where('id', $c)->value('opening_balance'));
        $this->assertEquals(2500, $this->bal($c));
    }

    public function test_client_with_transactions_cannot_be_deleted(): void
    {
        $c = $this->client(0);
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 50, 'date' => '2026-12-02']);
        $this->delete('/delete-client/'.$c);
        $this->assertDatabaseHas('client_creations', ['id' => $c]);
    }

    public function test_bank_balance_follows_opening_plus_transactions(): void
    {
        $this->post('/save-bank-account', ['account_name' => 'DBBL', 'currentBalance' => 10000]);
        $acc = (int) DB::table('bank_accounts')->value('id');
        $this->post('/save-bank-transaction', ['bank_account_id' => $acc, 'type' => 'Debit', 'amount' => 2500, 'date' => '2026-12-02']);
        $this->assertEquals(7500, (float) DB::table('bank_balances')->where('bank_account_id', $acc)->value('balance'));

        $this->post('/update-bank-account', ['id' => $acc, 'account_name' => 'DBBL', 'currentBalance' => 12000]);
        $this->assertEquals(9500, (float) DB::table('bank_balances')->where('bank_account_id', $acc)->value('balance'));
    }

    public function test_capital_subtracts_client_payable_and_uses_latest_mobile_entry(): void
    {
        $this->post('/save-bank-account', ['account_name' => 'Bank', 'currentBalance' => 10000]);
        $this->client(3000);   // we owe this client 3000
        $m = DB::table('mobile_accounts')->insertGetId(['business_id' => $this->biz->id, 'number' => '017', 'provider' => 'bKash']);
        DB::table('mobile_entries')->insert(['mobile_account_id' => $m, 'date' => now()->subDays(2)->toDateString(), 'balance' => 500]);

        DB::table('daily_cash_records')->insert(['business_id' => $this->biz->id, 'date' => now()->subDay()->toDateString(), 'type' => 'credit', 'amount' => 800]);
        DB::table('daily_cash_records')->insert(['business_id' => $this->biz->id, 'date' => now()->toDateString(), 'type' => 'debit', 'amount' => 300]);

        // running cash: 800 - 300 = 500
        config(['cashmanager.capital_cash_mode' => 'running']);
        $view = $this->get('/reports/capital-account')->assertOk()->viewData('capitalTotal');
        $this->assertEquals(10000 + 500 + 500 - 3000, $view);

        // today only (default, chosen by the owner): -300
        config(['cashmanager.capital_cash_mode' => 'today']);
        $view = $this->get('/reports/capital-account')->assertOk()->viewData('capitalTotal');
        $this->assertEquals(10000 + 500 - 300 - 3000, $view);
    }

    public function test_second_business_can_save_same_settings_key(): void
    {
        $this->post('/settings', ['site_name' => 'First']);
        $other = Business::create(['name' => 'B2', 'slug' => 'b2']);
        auth()->user()->businesses()->attach($other->id, ['role' => 'owner']);
        $this->withSession(['business_id' => $other->id])->post('/settings', ['site_name' => 'Second'])->assertSessionHasNoErrors();
        $this->assertEquals(2, DB::table('configs')->where('key', 'site_name')->count());
    }

    public function test_migration_backfill_keeps_existing_current_balances(): void
    {
        // old-style data: saved current balance, no opening balance stored
        $c = DB::table('client_creations')->insertGetId(['client_name' => 'Old', 'business_id' => $this->biz->id]);
        DB::table('client_balances')->insert(['client_id' => $c, 'business_id' => $this->biz->id, 'balance' => 1700]);
        DB::table('transactions')->insert(['transaction_client_name' => $c, 'type' => 'Credit', 'amount' => 1000, 'date' => '2026-12-01', 'business_id' => $this->biz->id]);
        DB::table('transactions')->insert(['transaction_client_name' => $c, 'type' => 'Debit', 'amount' => 300, 'date' => '2026-12-02', 'business_id' => $this->biz->id]);

        (require database_path('migrations/2026_12_16_000001_add_opening_balance_to_clients_and_bank_accounts.php'))->up();

        $this->assertEquals(1000, (float) DB::table('client_creations')->where('id', $c)->value('opening_balance'));
        $this->artisan('ledger:recalculate')->expectsOutputToContain('No differences found')->assertSuccessful();
    }
}
