<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Step 3: column types, foreign keys, activity log. */
class Step3DatabaseTest extends TestCase
{
    use RefreshDatabase;

    private Business $biz;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'Owner', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $this->biz->id]);
    }

    public function test_transaction_columns_have_real_types(): void
    {
        $cols = collect(\Illuminate\Support\Facades\Schema::getColumns('transactions'))->keyBy('name');
        $this->assertStringContainsString('date', strtolower($cols['date']['type_name']));
        $this->assertStringContainsString('int', strtolower($cols['transaction_client_name']['type_name']));
    }

    public function test_balance_row_is_unique_per_client(): void
    {
        $this->post('/save-client', ['fullName' => 'X', 'clientOpBalance' => 10, 'registerDate' => '2026-12-01']);
        $c = DB::table('client_creations')->value('id');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('client_balances')->insert(['client_id' => $c, 'business_id' => $this->biz->id, 'balance' => 1]);
    }

    public function test_changes_are_logged_with_old_values(): void
    {
        $this->post('/save-client', ['fullName' => 'Karim', 'clientOpBalance' => 0, 'registerDate' => '2026-12-01']);
        $c = DB::table('client_creations')->value('id');
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 700, 'date' => '2026-12-02']);
        $t = DB::table('transactions')->value('id');
        $this->post('/save-transaction', ['itemId' => $t, 'clientId' => $c, 'type' => 'Credit', 'amount' => 900, 'date' => '2026-12-02']);
        $this->delete('/delete-transaction/'.$t);

        $logs = DB::table('activity_logs')->where('subject', 'transactions')->orderBy('id')->get();
        $this->assertEquals(['created', 'updated', 'deleted'], $logs->pluck('action')->all());
        $this->assertEquals(900, (float) json_decode($logs[2]->before, true)['amount']);

        $page = $this->get('/activity-log')->assertOk()->getContent();
        $this->assertStringContainsString('Owner', $page);
    }

    public function test_activity_log_needs_permission(): void
    {
        $cashier = User::create(['name' => 'c', 'email' => 'c@c.c', 'password' => Hash::make('password123'), 'role' => 'cashier', 'permissions' => []]);
        $cashier->businesses()->attach($this->biz->id, ['role' => 'member']);
        $this->actingAs($cashier)->get('/activity-log')->assertForbidden();
    }
}
