<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Step 1 checks: debug route gone, route permissions, business isolation,
 * delete buttons work with DELETE.
 */
class Step1SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $perms = []): array
    {
        $user = User::create([
            'name' => $role, 'email' => $role.uniqid().'@test.local',
            'password' => Hash::make('password123'), 'role' => $role, 'permissions' => $perms,
        ]);
        $biz = Business::create(['name' => 'Biz '.$role, 'slug' => uniqid()]);
        $user->businesses()->attach($biz->id, ['role' => 'owner']);
        return [$user, $biz];
    }

    public function test_debug_route_is_removed(): void
    {
        $this->get('/debug/utf?table=users&column=password&id=1')->assertNotFound();
    }

    public function test_cashier_without_permission_is_blocked(): void
    {
        [$cashier, $biz] = $this->makeUser('cashier', ['transactions.view']);
        $this->actingAs($cashier)->withSession(['business_id' => $biz->id]);

        $this->get('/settings')->assertForbidden();
        $this->get('/bank-manage')->assertForbidden();
        $this->get('/reports/capital-account')->assertForbidden();
        $this->get('/transaction-list')->assertOk();
    }

    public function test_cannot_delete_other_business_bank_transaction(): void
    {
        [$admin, $bizA] = $this->makeUser('superAdmin');
        $bizB = Business::create(['name' => 'Other', 'slug' => 'other']);
        $accB = DB::table('bank_accounts')->insertGetId(['account_name' => 'B', 'business_id' => $bizB->id]);
        $txnB = DB::table('bank_transactions')->insertGetId([
            'bank_account_id' => $accB, 'business_id' => $bizB->id,
            'transaction_type' => 'Credit', 'amount' => 500, 'transaction_date' => '2026-12-01',
        ]);

        $this->actingAs($admin)->withSession(['business_id' => $bizA->id])
            ->delete('/delete-bank-transaction/'.$txnB);

        $this->assertDatabaseHas('bank_transactions', ['id' => $txnB]);
    }

    public function test_single_delete_client_works(): void
    {
        [$admin, $biz] = $this->makeUser('superAdmin');
        $this->actingAs($admin)->withSession(['business_id' => $biz->id]);
        $this->post('/save-client', [
            'fullName' => 'Rahim', 'clientOpBalance' => 100, 'registerDate' => '2026-12-01',
        ])->assertRedirect();
        $id = DB::table('client_creations')->value('id');

        $this->delete('/delete-client/'.$id)->assertRedirect();

        $this->assertDatabaseMissing('client_creations', ['id' => $id]);
        $this->assertDatabaseMissing('client_balances', ['client_id' => $id]);
    }

    public function test_get_on_delete_url_no_longer_deletes(): void
    {
        [$admin, $biz] = $this->makeUser('superAdmin');
        $this->actingAs($admin)->withSession(['business_id' => $biz->id]);
        $id = DB::table('sources')->insertGetId(['source_name' => 'Shop', 'business_id' => $biz->id]);

        $this->get('/delete-source/'.$id)->assertStatus(405);
        $this->assertDatabaseHas('sources', ['id' => $id]);
    }

    public function test_bank_transaction_moved_to_other_account_updates_both_balances(): void
    {
        [$admin, $biz] = $this->makeUser('superAdmin');
        $this->actingAs($admin)->withSession(['business_id' => $biz->id]);
        $a = DB::table('bank_accounts')->insertGetId(['account_name' => 'A', 'business_id' => $biz->id]);
        $b = DB::table('bank_accounts')->insertGetId(['account_name' => 'B', 'business_id' => $biz->id]);

        $this->post('/save-bank-transaction', ['bank_account_id' => $a, 'type' => 'Credit', 'amount' => 1000, 'date' => '2026-12-01']);
        $txn = DB::table('bank_transactions')->value('id');
        $this->post('/save-bank-transaction', ['bank_account_id' => $b, 'type' => 'Credit', 'amount' => 1000, 'date' => '2026-12-01', 'itemId' => $txn]);

        $this->assertEquals(0, (float) DB::table('bank_balances')->where('bank_account_id', $a)->value('balance'));
        $this->assertEquals(1000, (float) DB::table('bank_balances')->where('bank_account_id', $b)->value('balance'));
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'x@test.local', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'x@test.local', 'password' => 'wrong'])->assertStatus(429);
    }
}
