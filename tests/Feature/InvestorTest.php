<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Services\CapitalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Investors: capital, monthly profit, profit reserve and payouts. */
class InvestorTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16));
        $this->user = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $this->user->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($this->user)->withSession(['business_id' => $this->biz->id]);
    }

    private function investor(string $name = 'Karim', float $amount = 100000, float $pct = 24, string $start = '2026-10-01'): int
    {
        $this->post('/investors', ['name' => $name, 'profit_percent' => $pct, 'start_date' => $start, 'amount' => $amount]);
        return (int) DB::table('investors')->where('name', $name)->value('id');
    }

    public function test_investor_is_added_with_first_investment_and_monthly_profit(): void
    {
        $id = $this->investor();
        $this->assertEquals(100000, (float) DB::table('investor_entries')->where('investor_id', $id)->where('type', 'invest')->sum('amount'));

        $this->get('/investors')->assertOk()->assertSee('Karim')->assertSee('৳ 100,000', false)->assertSee('৳ 2,000', false);
        $this->get("/investors/{$id}")->assertOk()->assertSee('October 2026')->assertSee('December 2026')->assertSee('to reserve');
    }

    public function test_profit_moves_to_reserve_once_and_is_paid_from_it(): void
    {
        $id = $this->investor();
        // given 1 Oct: first month done 1 Nov, second 1 Dec; nothing falls in October
        $this->post("/investors/{$id}/reserve", ['month' => '2026-10'])->assertSessionHas('error');
        $this->post("/investors/{$id}/reserve", ['month' => '2026-11'])->assertSessionHas('success');
        $this->post("/investors/{$id}/reserve", ['month' => '2026-11'])->assertSessionHas('error');
        $this->post('/investors/reserve-all', ['month' => '2026-12'])->assertSessionHas('success');
        $this->assertEquals(4000, (float) DB::table('investor_entries')->where('investor_id', $id)->where('type', 'reserve')->sum('amount'));

        // can't pay more than the reserve
        $this->post("/investors/{$id}/entries", ['type' => 'payout', 'amount' => 5000, 'date' => '2026-12-10'])->assertSessionHasErrors('amount');
        $this->post("/investors/{$id}/entries", ['type' => 'payout', 'amount' => 4000, 'date' => '2026-12-10'])->assertSessionHas('success');

        $this->get("/investors/{$id}")->assertOk()->assertSee('Profit paid');
        $this->assertEquals(0, \App\Services\InvestorService::reserveHeld($id));
    }

    private function firstInvestment(int $investorId): int
    {
        return (int) DB::table('investor_investments')->where('investor_id', $investorId)->orderBy('id')->value('id');
    }

    public function test_reserved_month_keeps_its_amount_when_percent_changes(): void
    {
        $id = $this->investor();
        $this->post("/investors/{$id}/reserve", ['month' => '2026-11']);
        $this->post('/investors/investments/'.$this->firstInvestment($id).'/update', ['profit_percent' => 36])->assertSessionHas('success');
        $this->assertEquals(2000, (float) DB::table('investor_entries')->where('investor_id', $id)->where('month', '2026-11')->value('amount'));
        $this->post("/investors/{$id}/reserve", ['month' => '2026-12']);
        $this->assertEquals(3000, (float) DB::table('investor_entries')->where('investor_id', $id)->where('month', '2026-12')->value('amount'));
    }

    public function test_withdraw_reduces_capital_and_cannot_exceed_it(): void
    {
        $id = $this->investor();
        $inv = $this->firstInvestment($id);
        $this->post("/investors/{$id}/entries", ['type' => 'withdraw', 'amount' => 100, 'date' => '2026-12-01'])->assertSessionHasErrors('investment_id');
        $this->post("/investors/{$id}/entries", ['type' => 'withdraw', 'investment_id' => $inv, 'amount' => 200000, 'date' => '2026-12-01'])->assertSessionHasErrors('amount');
        $this->post("/investors/{$id}/entries", ['type' => 'withdraw', 'investment_id' => $inv, 'amount' => 40000, 'date' => '2026-12-01'])->assertSessionHas('success');
        $this->assertEquals(60000, \App\Services\InvestorService::capitalAsOf($id));
    }

    public function test_several_investments_each_earn_their_own_percent(): void
    {
        $id = $this->investor('Karim', 100000, 24, '2026-10-01');                 // 2,000 a month
        $this->post("/investors/{$id}/investments", ['amount' => 60000, 'profit_percent' => 20, 'date' => '2026-11-10'])->assertSessionHas('success'); // 1,000 a month
        $this->post("/investors/{$id}/investments", ['amount' => 120000, 'profit_percent' => 19, 'date' => '2026-12-05'])->assertSessionHas('success'); // 1,900 a month

        $this->assertEquals(3, DB::table('investor_investments')->where('investor_id', $id)->count());
        $inv = \App\Models\Investor::find($id);
        // months are counted from each investment's own date
        $this->assertEquals(0, \App\Services\InvestorService::monthProfit($inv, '2026-10')['profit']);
        $this->assertEquals(2000, \App\Services\InvestorService::monthProfit($inv, '2026-11')['profit']);   // 1 Oct–1 Nov
        $this->assertEquals(3000, \App\Services\InvestorService::monthProfit($inv, '2026-12')['profit']);   // + 10 Nov–10 Dec; 5 Dec one is done on 5 Jan

        $this->post("/investors/{$id}/reserve", ['month' => '2026-11']);
        $this->post("/investors/{$id}/reserve", ['month' => '2026-12']);
        $this->assertEquals(5000, \App\Services\InvestorService::reserveHeld($id));
        $this->assertEquals(3, DB::table('investor_entries')->where('investor_id', $id)->where('type', 'reserve')->count());

        $this->get("/investors/{$id}")->assertOk()->assertSee('৳ 280,000', false)->assertSee('19%')->assertSee('20%')->assertSee('৳ 4,900', false);
        $this->get('/investors')->assertOk()->assertSee('19–24%');

        // capital returned on the completion day still earns that month
        $second = (int) DB::table('investor_investments')->where('investor_id', $id)->orderBy('id')->skip(1)->value('id');
        $this->post("/investors/{$id}/entries", ['type' => 'withdraw', 'investment_id' => $second, 'amount' => 60000, 'date' => '2026-12-10'])->assertSessionHas('success');
        $this->assertEquals(0, \App\Services\InvestorService::investmentCapitalAsOf($second));
        $this->assertEquals(1000, (float) collect(\App\Services\InvestorService::monthProfit($inv, '2026-12')['lines'])->firstWhere('investment_id', $second)['profit']);
    }

    public function test_profit_not_due_yet_is_not_moved_and_month_end_dates_are_kept(): void
    {
        $id = $this->investor('Rafiq', 120000, 12, '2026-11-20');   // first month done 20 Dec, today is 16 Dec
        $inv = \App\Models\Investor::find($id);
        $line = collect(\App\Services\InvestorService::monthProfit($inv, '2026-12')['lines'])->first();
        $this->assertFalse($line['due']);
        $this->post("/investors/{$id}/reserve", ['month' => '2026-12'])->assertSessionHas('error');
        $this->get("/investors/{$id}")->assertOk()->assertSee('not due yet')->assertSee('20 Dec 2026');

        $this->assertEquals('2027-02-28', \App\Services\InvestorService::periodEnd('2027-01-31', 1)->toDateString());
        $this->assertEquals('2027-03-31', \App\Services\InvestorService::periodEnd('2027-01-31', 2)->toDateString());
    }

    public function test_investment_with_reserved_profit_cannot_be_deleted(): void
    {
        $id = $this->investor();
        $iid = $this->firstInvestment($id);
        $this->post("/investors/{$id}/reserve", ['month' => '2026-11']);
        $this->delete("/investors/investments/{$iid}")->assertSessionHas('error');
        $this->post("/investors/{$id}/investments", ['amount' => 500, 'profit_percent' => 10, 'date' => '2026-12-01']);
        $new = (int) DB::table('investor_investments')->max('id');
        $this->delete("/investors/investments/{$new}")->assertSessionHas('success');
        $this->assertEquals(0, DB::table('investor_entries')->where('investment_id', $new)->count());
    }

    public function test_capital_report_shows_investor_capital_and_owner_net(): void
    {
        $this->investor();
        $s = CapitalService::summary($this->biz->id);
        $this->assertEquals(100000, $s['investorCapital']);
        $this->assertEquals($s['capitalTotal'] - 100000, $s['ownerNet']);
        $this->get('/reports/capital-account')->assertOk()->assertSee('Investor capital')->assertSee('Your own profit');
    }

    public function test_investor_with_records_is_not_deleted_and_other_business_is_hidden(): void
    {
        $id = $this->investor();
        $this->delete("/investors/{$id}")->assertSessionHas('error');
        $this->assertDatabaseHas('investors', ['id' => $id]);

        $other = Business::create(['name' => 'C', 'slug' => 'c']);
        $this->user->businesses()->attach($other->id, ['role' => 'owner']);
        $this->withSession(['business_id' => $other->id])->get("/investors/{$id}")->assertNotFound();
    }

    public function test_user_without_permission_cannot_open_investors(): void
    {
        $u = User::create(['name' => 'c', 'email' => 'c@c.c', 'password' => Hash::make('password123'), 'role' => 'cashier', 'permissions' => ['transactions.create']]);
        $u->businesses()->attach($this->biz->id, ['role' => 'member']);
        $this->actingAs($u)->get('/investors')->assertStatus(403);
    }
}
