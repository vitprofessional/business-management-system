<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Config;
use App\Models\User;
use App\Services\ClosingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Daily closing page: balances as of a day, change vs yesterday, profit, missing entries. */
class ClosingTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;
    private int $client;
    private int $bank;
    private int $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(18, 0));
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
        $this->post('/save-client', ['fullName' => 'Rahim', 'clientOpBalance' => 0, 'registerDate' => '2026-12-01']);
        $this->client = (int) DB::table('client_creations')->value('id');
        $this->bank = DB::table('bank_accounts')->insertGetId(['account_name' => 'Main', 'account_number' => '1', 'business_id' => $this->biz->id, 'opening_balance' => 10000]);
        $this->mobile = DB::table('mobile_accounts')->insertGetId(['business_id' => $this->biz->id, 'provider' => 'bKash', 'number' => '017']);
        session(['business_id' => $this->biz->id]);
        Config::set('mobile_rate_agent', '5');
    }

    public function test_capital_change_and_profit(): void
    {
        DB::table('mobile_entries')->insert(['mobile_account_id' => $this->mobile, 'date' => '2026-12-15', 'balance' => 2000]);
        DB::table('mobile_entries')->insert(['mobile_account_id' => $this->mobile, 'date' => '2026-12-16', 'balance' => 3000]);
        // client gives us 4,000 into the bank today: we owe him 4,000, bank +4,000
        $this->post('/save-transaction', ['clientId' => $this->client, 'type' => 'Credit', 'amount' => 4000, 'date' => '2026-12-16', 'channel' => 'bank:'.$this->bank])->assertSessionHasNoErrors();
        // mobile send of 10,000 at agent rate 5 per 1,000 = 50 profit; client now owes 6,000
        $this->post('/save-transaction', ['clientId' => $this->client, 'type' => 'Debit', 'amount' => 10000, 'date' => '2026-12-16', 'channel' => 'mobile:'.$this->mobile, 'mobile_mode' => 'agent'])->assertSessionHasNoErrors();
        $this->post('/bank-profit', ['date' => '2026-12-16', 'amount' => 300]);
        $this->post('/income-expense', ['type' => 'expense', 'new_category' => 'Tea', 'amount' => 100, 'date' => '2026-12-16', 'channel' => 'cash']);
        $this->post('/income-expense', ['type' => 'income', 'new_category' => 'Fee', 'amount' => 20, 'date' => '2026-12-10']);

        $s = ClosingService::snapshot($this->biz->id, '2026-12-16');
        $b = $s['balances'];
        $this->assertEquals(14000, $b['totalBank']);
        $this->assertEquals(3000, $b['totalMobile']);
        $this->assertEquals(-100, $b['cash']);
        $this->assertEquals(6000, $b['theyOwe']);
        $this->assertEquals(0, $b['weOwe']);
        $this->assertEquals(14000 + 3000 - 100 + 6000, $b['capital']);
        $this->assertEquals(10000 + 2000, $s['previousCapital']);
        $this->assertEquals(50, $s['day']['mobileProfit']);
        $this->assertEquals(50 + 300 - 100, $s['day']['net']);
        $this->assertEquals(50 + 300 + 20 - 100, $s['month']['net']);
        $this->assertSame([], $s['missing']);

        $this->get('/daily-closing?date=2026-12-16')->assertOk()->assertSee('Rahim')->assertSee('22,900');
    }

    public function test_missing_entries_and_past_day_view(): void
    {
        $s = ClosingService::snapshot($this->biz->id, '2026-12-16');
        $this->assertCount(3, $s['missing']);
        $this->get('/daily-closing')->assertOk()->assertSee('Still to enter')->assertSee('Bank profit');
        // a future date is capped at today
        $this->get('/daily-closing?date=2027-01-05')->assertOk()->assertSee('2026');
    }

    public function test_investor_capital_is_shown_against_owner_net(): void
    {
        $this->post('/investors', ['name' => 'Karim', 'amount' => 5000, 'profit_percent' => 12, 'start_date' => '2026-11-16'])->assertSessionHasNoErrors();
        $s = ClosingService::snapshot($this->biz->id, '2026-12-16');
        $this->assertEquals(5000, $s['investors']['capital']);
        $this->assertEquals(50, $s['investors']['dueToday']);
        $this->assertEquals($s['balances']['capital'] - 5000, $s['ownerNet']);
    }

    public function test_needs_capital_report_permission(): void
    {
        $u = User::create(['name' => 'c', 'email' => 'c@c.c', 'password' => Hash::make('password123'), 'role' => 'cashier']);
        $u->businesses()->attach($this->biz->id, ['role' => 'member']);
        $this->actingAs($u)->get('/daily-closing')->assertStatus(403);
    }
}
