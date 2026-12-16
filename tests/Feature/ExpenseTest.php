<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Income & expense entries, categories and their linked cash/bank rows. */
class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;
    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16));
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
        $this->bank = DB::table('bank_accounts')->insertGetId(['account_name' => 'Main', 'account_number' => '1', 'business_id' => $this->biz->id, 'opening_balance' => 10000]);
    }

    private function bankBalance(): float
    {
        return (float) DB::table('bank_balances')->where('bank_account_id', $this->bank)->value('balance');
    }

    public function test_expense_from_bank_and_income_into_cash_with_new_categories(): void
    {
        $this->post('/income-expense', ['type' => 'expense', 'new_category' => 'Office rent', 'amount' => 3000, 'date' => '2026-12-16', 'channel' => 'bank:'.$this->bank])->assertSessionHas('success');
        $this->assertEquals(7000, $this->bankBalance());
        $this->post('/income-expense', ['type' => 'income', 'new_category' => 'Commission', 'amount' => 500, 'date' => '2026-12-16', 'channel' => 'cash'])->assertSessionHas('success');
        $this->assertEquals('credit', DB::table('daily_cash_records')->whereNotNull('expense_id')->value('type'));
        $this->assertEquals(2, DB::table('expense_categories')->count());

        $this->get('/income-expense')->assertOk()->assertSee('Office rent')->assertSee('Commission')
            ->assertSee('৳ 3,000', false)->assertSee('−৳ 2,500', false);
    }

    public function test_editing_moves_linked_row_and_delete_removes_it(): void
    {
        $this->post('/income-expense', ['type' => 'expense', 'amount' => 1000, 'date' => '2026-12-16', 'channel' => 'bank:'.$this->bank]);
        $id = (int) DB::table('expenses')->value('id');
        $this->post('/income-expense', ['id' => $id, 'type' => 'expense', 'amount' => 1200, 'date' => '2026-12-16', 'channel' => 'cash']);
        $this->assertEquals(10000, $this->bankBalance());
        $this->assertEquals(1200, (float) DB::table('daily_cash_records')->where('expense_id', $id)->value('amount'));

        // the cash page cannot delete it on its own
        $cashId = (int) DB::table('daily_cash_records')->where('expense_id', $id)->value('id');
        $this->delete("/mobile-banking/cash-records/{$cashId}")->assertSessionHas('error');

        $this->delete("/income-expense/{$id}")->assertSessionHas('success');
        $this->assertEquals(0, DB::table('daily_cash_records')->count());
    }

    public function test_linked_bank_row_is_locked_on_bank_pages(): void
    {
        $this->post('/income-expense', ['type' => 'expense', 'amount' => 1000, 'date' => '2026-12-16', 'channel' => 'bank:'.$this->bank]);
        $id = (int) DB::table('expenses')->value('id');
        $btx = (int) DB::table('bank_transactions')->value('id');
        $this->get("/bank-transaction?id={$btx}")->assertRedirect(route('expenses.index', ['edit' => $id]));
        $this->delete("/delete-bank-transaction/{$btx}")->assertSessionHas('error');
        $this->get('/bank-transaction-list?range=all')->assertOk()->assertSee('income/expense');
    }

    public function test_used_category_is_kept_and_wrong_type_category_is_refused(): void
    {
        $this->post('/income-expense', ['type' => 'expense', 'new_category' => 'Salary', 'amount' => 100, 'date' => '2026-12-16']);
        $cat = (int) DB::table('expense_categories')->value('id');
        $this->delete("/income-expense/categories/{$cat}")->assertSessionHas('error');
        $this->post('/income-expense', ['type' => 'income', 'category_id' => $cat, 'amount' => 5, 'date' => '2026-12-16'])->assertSessionHasErrors('category_id');
        $this->post('/income-expense/categories', ['id' => $cat, 'name' => 'Staff salary'])->assertSessionHas('success');
        $this->assertEquals('Staff salary', DB::table('expense_categories')->value('name'));
    }
}
