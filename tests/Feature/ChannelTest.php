<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Client transactions with a channel: bank/cash linking and mobile profit. */
class ChannelTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;
    private int $client;
    private int $bank;
    private int $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);

        $this->post('/save-client', ['fullName' => 'Rahim', 'clientOpBalance' => 0, 'registerDate' => '2026-12-01']);
        $this->client = (int) DB::table('client_creations')->value('id');
        $bm = DB::table('bank_manages')->insertGetId(['bank_name' => 'DBBL', 'branch_name' => 'X', 'routing_number' => '1', 'business_id' => $this->biz->id]);
        $this->bank = DB::table('bank_accounts')->insertGetId(['account_name' => 'Main', 'account_number' => '111', 'bank_manage_id' => $bm, 'business_id' => $this->biz->id, 'opening_balance' => 1000]);
        $this->mobile = DB::table('mobile_accounts')->insertGetId(['business_id' => $this->biz->id, 'provider' => 'bKash', 'number' => '01700000000']);
        session(['business_id' => $this->biz->id]);
        Config::set('mobile_rate_agent', '4');
        Config::set('mobile_rate_personal', '7.5');
    }

    private function save(array $over = []): int
    {
        $this->post('/save-transaction', $over + ['clientId' => $this->client, 'type' => 'Credit', 'amount' => 5000, 'date' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        return (int) DB::table('transactions')->max('id');
    }

    private function bankBalance(): float
    {
        return (float) DB::table('bank_balances')->where('bank_account_id', $this->bank)->value('balance');
    }

    public function test_bank_channel_writes_bank_entry_and_follows_edits_and_delete(): void
    {
        $id = $this->save(['channel' => 'bank:'.$this->bank]);
        $this->assertEquals(6000, $this->bankBalance());
        $this->assertEquals(1, DB::table('bank_transactions')->where('client_transaction_id', $id)->count());

        $this->post('/save-transaction', ['itemId' => $id, 'clientId' => $this->client, 'type' => 'Debit', 'amount' => 300, 'date' => now()->toDateString(), 'channel' => 'bank:'.$this->bank]);
        $this->assertEquals(700, $this->bankBalance());
        $this->assertEquals(1, DB::table('bank_transactions')->count());

        // moved to cash: bank entry goes, cash entry comes
        $this->post('/save-transaction', ['itemId' => $id, 'clientId' => $this->client, 'type' => 'Debit', 'amount' => 300, 'date' => now()->toDateString(), 'channel' => 'cash']);
        $this->assertEquals(1000, $this->bankBalance());
        $this->assertEquals(0, DB::table('bank_transactions')->count());
        $this->assertEquals('debit', DB::table('daily_cash_records')->where('client_transaction_id', $id)->value('type'));

        $this->delete("/delete-transaction/{$id}");
        $this->assertEquals(0, DB::table('daily_cash_records')->count());
    }

    public function test_linked_bank_entry_cannot_be_changed_from_the_bank_side(): void
    {
        $id = $this->save(['channel' => 'bank:'.$this->bank]);
        $btx = (int) DB::table('bank_transactions')->value('id');
        $this->delete("/delete-bank-transaction/{$btx}")->assertSessionHas('error');
        $this->get("/bank-transaction?id={$btx}")->assertRedirect(route('transactionEdit', ['id' => $id]));
        $this->post('/bank-transactions/bulk-delete', ['ids' => [$btx]]);
        $this->assertEquals(1, DB::table('bank_transactions')->count());
        $this->get('/bank-transaction-list?range=all')->assertOk()->assertSee('client');
    }

    public function test_mobile_channel_defaults_to_agent_and_profit_is_hidden_from_client_report(): void
    {
        $id = $this->save(['channel' => 'mobile:'.$this->mobile]);
        $t = DB::table('transactions')->find($id);
        $this->assertEquals('agent', $t->mobile_mode);
        $this->assertEquals(20, (float) $t->profit);   // 5000 × 4 ÷ 1000

        $id2 = $this->save(['channel' => 'mobile:'.$this->mobile, 'mobile_mode' => 'personal', 'amount' => 2000]);
        $this->assertEquals(15, (float) DB::table('transactions')->where('id', $id2)->value('profit'));
        $this->assertEquals(0, DB::table('bank_transactions')->count() + DB::table('daily_cash_records')->count());

        // a later rate change does not change saved transactions
        $this->post('/mobile-banking/rates', ['rate_agent' => 10, 'rate_personal' => 12])->assertSessionHas('success');
        $this->post('/save-transaction', ['itemId' => $id, 'clientId' => $this->client, 'type' => 'Credit', 'amount' => 5000, 'date' => now()->toDateString(), 'channel' => 'mobile:'.$this->mobile, 'mobile_mode' => 'agent', 'description' => 'edited']);
        $this->assertEquals(20, (float) DB::table('transactions')->where('id', $id)->value('profit'));

        $this->get('/transaction-list?range=all')->assertOk()->assertSee('bKash')->assertSee('Personal')->assertSee('Mobile profit');
        $this->get('/reports/client-transaction?client='.$this->client.'&range=all')->assertOk()
            ->assertSee('bKash')->assertDontSee('Personal')->assertDontSee('Agent');
    }

    public function test_channel_from_another_business_is_rejected(): void
    {
        $other = DB::table('mobile_accounts')->insertGetId(['business_id' => 999, 'provider' => 'Nagad', 'number' => '019']);
        $this->post('/save-transaction', ['clientId' => $this->client, 'type' => 'Credit', 'amount' => 5, 'date' => now()->toDateString(), 'channel' => 'mobile:'.$other])
            ->assertSessionHasErrors('channel');
    }

    public function test_form_shows_channels_and_rates(): void
    {
        $this->get('/transaction-creation')->assertOk()->assertSee('Cash in hand')->assertSee('DBBL · Main (111)', false)->assertSee('bKash · 01700000000')->assertSee('৳ 4 / 1,000', false);
        $this->get('/mobile-banking/providers')->assertOk()->assertSee('Profit rates');
    }
}
