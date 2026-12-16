<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Daily bank profit typed in by hand. */
class BankProfitTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16));
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
    }

    public function test_one_entry_per_day_and_month_total(): void
    {
        $this->post('/bank-profit', ['date' => '2026-12-16', 'amount' => 1500])->assertSessionHas('success');
        $this->post('/bank-profit', ['date' => '2026-12-16', 'amount' => 1750, 'note' => 'corrected'])->assertSessionHas('success');
        $this->post('/bank-profit', ['date' => '2026-12-15', 'amount' => -200])->assertSessionHas('success');
        $this->assertEquals(2, DB::table('bank_profits')->count());

        $this->get('/bank-profit')->assertOk()->assertSee('৳ 1,750', false)->assertSee('৳ 1,550', false)->assertSee('−৳ 200', false)->assertSee('corrected');
        $this->get('/bank-profit?month=2026-11')->assertOk()->assertSee('No bank profit entered');
    }

    public function test_future_date_is_refused_and_entries_are_per_business(): void
    {
        $this->post('/bank-profit', ['date' => '2026-12-20', 'amount' => 10])->assertSessionHasErrors('date');
        $this->post('/bank-profit', ['date' => '2026-12-16', 'amount' => 10]);
        $id = (int) DB::table('bank_profits')->value('id');

        $other = Business::create(['name' => 'C', 'slug' => 'c']);
        $this->withSession(['business_id' => $other->id])->delete("/bank-profit/{$id}")->assertNotFound();
        $this->withSession(['business_id' => $this->biz->id])->delete("/bank-profit/{$id}")->assertSessionHas('success');
        $this->assertEquals(0, DB::table('bank_profits')->count());
    }

    public function test_needs_permission(): void
    {
        $u = User::create(['name' => 'c', 'email' => 'c@c.c', 'password' => Hash::make('password123'), 'role' => 'cashier', 'permissions' => ['bank.manage']]);
        $u->businesses()->attach($this->biz->id, ['role' => 'member']);
        $this->actingAs($u)->get('/bank-profit')->assertStatus(403);
    }
}
