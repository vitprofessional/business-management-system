<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Services\CapitalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Rebuilt Mobile banking, Providers and Cash in hand pages. */
class PagesMobileTest extends TestCase
{
    use RefreshDatabase;

    protected $biz;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
    }

    public function test_balances_for_many_numbers_saved_at_once_and_updated_not_duplicated(): void
    {
        $this->post('/mobile-banking/providers', ['name' => 'bKash']);
        $pid = DB::table('mobile_providers')->value('id');
        $this->post('/mobile-banking/accounts', ['provider_id' => $pid, 'number' => '01711000000'])->assertRedirect(route('mobile.index'));
        $this->post('/mobile-banking/accounts', ['number' => '01811000000']);
        [$a, $b] = DB::table('mobile_accounts')->orderBy('id')->pluck('id')->all();
        $day = now()->toDateString();

        $this->post('/mobile-banking', ['date' => $day, 'balances' => [$a => 1000, $b => '']])->assertRedirect(route('mobile.index', ['date' => $day]));
        $this->post('/mobile-banking', ['date' => $day, 'balances' => [$a => 1500, $b => 200]])->assertSessionHas('success');
        $this->assertSame(2, DB::table('mobile_entries')->count());
        $this->assertEquals(1500, DB::table('mobile_entries')->where('mobile_account_id', $a)->value('balance'));

        $this->post('/mobile-banking', ['date' => $day, 'balances' => [$a => '']])->assertSessionHasErrors('balances');

        $this->get('/mobile-banking')->assertOk()->assertSee('01711000000')->assertSee('bKash')->assertSee('৳ 1,700');
    }

    public function test_previous_balance_is_carried_and_used_in_totals(): void
    {
        $this->post('/mobile-banking/accounts', ['number' => '017']);
        $this->post('/mobile-banking/accounts', ['number' => '018']);
        [$a, $b] = DB::table('mobile_accounts')->orderBy('id')->pluck('id')->all();
        $this->post('/mobile-banking', ['date' => now()->subDays(3)->toDateString(), 'balances' => [$a => 300, $b => 700]]);
        $this->post('/mobile-banking', ['date' => now()->toDateString(), 'balances' => [$a => 500]]);

        // b keeps its older 700, a moves 300 -> 500
        $this->assertEquals(1200, CapitalService::mobileTotalAsOf($this->biz->id, now()->toDateString()));
        $this->assertEquals(1000, CapitalService::mobileTotalAsOf($this->biz->id, now()->toDateString(), true));
        $this->get('/mobile-banking')->assertOk()->assertSee('1 / 2')->assertSee('+৳ 200');
        $this->get('/mobile-banking?date='.now()->subDays(3)->toDateString())->assertOk()->assertSee('2 / 2');
    }

    public function test_number_cannot_be_renamed_to_an_existing_one(): void
    {
        $this->post('/mobile-banking/accounts', ['number' => '017']);
        $this->post('/mobile-banking/accounts', ['number' => '018']);
        $this->post('/mobile-banking/accounts', ['number' => '017'])->assertSessionHasErrors('number');
        $b = DB::table('mobile_accounts')->where('number', '018')->value('id');
        $this->post('/mobile-banking/accounts/update', ['id' => $b, 'number' => '017'])->assertSessionHasErrors('number');
        $this->assertSame(2, DB::table('mobile_accounts')->count());
    }

    public function test_provider_rename_follows_numbers_and_used_provider_is_kept(): void
    {
        $this->post('/mobile-banking/providers', ['name' => 'bKash']);
        $this->post('/mobile-banking/providers', ['name' => 'bKash'])->assertSessionHasErrors('name');
        $pid = DB::table('mobile_providers')->value('id');
        $this->post('/mobile-banking/accounts', ['provider_id' => $pid, 'number' => '017']);

        $this->post('/mobile-banking/providers/update', ['id' => $pid, 'name' => 'bKash Agent'])->assertSessionHas('success');
        $this->assertSame('bKash Agent', DB::table('mobile_accounts')->value('provider'));

        $this->delete('/mobile-banking/providers/'.$pid)->assertSessionHas('error');
        $this->assertDatabaseHas('mobile_providers', ['id' => $pid]);
        $this->get('/mobile-banking/providers')->assertOk()->assertSee('bKash Agent');
    }

    public function test_cash_in_hand_records_for_a_chosen_day_and_reuses_descriptions(): void
    {
        $yesterday = now()->subDay()->toDateString();
        $this->post('/mobile-banking/cash-records', ['date' => $yesterday, 'type' => 'credit', 'amount' => 900, 'new_detail' => 'Shop sale'])
            ->assertRedirect(route('mobile.cashCalculator', ['date' => $yesterday]));
        $this->post('/mobile-banking/cash-records', ['date' => $yesterday, 'type' => 'debit', 'amount' => 150.5, 'new_detail' => 'Shop sale']);
        $this->assertSame(1, DB::table('transaction_details')->count());
        $this->post('/mobile-banking/cash-records', ['date' => $yesterday, 'type' => 'credit', 'amount' => 0])->assertSessionHasErrors('amount');

        $this->get('/mobile-banking/cash-calculator?date='.$yesterday)->assertOk()->assertSee('Shop sale')->assertSee('৳ 749.50');
        $this->get('/mobile-banking/cash-calculator')->assertOk()->assertSee('No cash records for this day yet.');

        $rid = DB::table('daily_cash_records')->where('type', 'debit')->value('id');
        $this->get('/mobile-banking/cash-calculator?date='.$yesterday.'&edit='.$rid)->assertOk()->assertSee('Edit record');
        $this->post('/mobile-banking/cash-records/update', ['id' => $rid, 'type' => 'debit', 'amount' => 100])
            ->assertRedirect(route('mobile.cashCalculator', ['date' => $yesterday]));
        $this->assertDatabaseHas('activity_logs', ['subject' => 'daily_cash_records', 'action' => 'updated']);

        $did = DB::table('transaction_details')->value('id');
        $this->deleteJson('/mobile-banking/transaction-details/'.$did)->assertStatus(422);
    }
}
