<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Rebuilt Clients & Transactions pages. */
class PagesClientsTest extends TestCase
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

    private function client(string $name, float $opening = 0): int
    {
        $this->post('/save-client', ['fullName' => $name, 'clientOpBalance' => $opening, 'registerDate' => '2026-12-01']);
        return (int) DB::table('client_creations')->where('client_name', $name)->value('id');
    }

    public function test_client_can_be_added_without_mobile_and_list_shows_balances(): void
    {
        $this->client('Rahim', 500);
        $this->client('Karim', -200);
        $this->get('/client-creation')->assertOk()
            ->assertSee('Rahim')->assertSee('owed to client')->assertSee('owed by client')
            ->assertSee('৳ 500', false)->assertSee('৳ 200', false);
    }

    public function test_transaction_saves_without_a_source_and_stays_on_form(): void
    {
        $c = $this->client('Rahim');
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 12.5, 'date' => now()->toDateString()])
            ->assertRedirect(route('transactionCreation'));
        $this->assertEquals(12.5, (float) DB::table('client_balances')->where('client_id', $c)->value('balance'));
    }

    public function test_source_from_another_business_is_rejected(): void
    {
        $c = $this->client('Rahim');
        $other = Business::create(['name' => 'O', 'slug' => 'o']);
        $sid = DB::table('sources')->insertGetId(['business_id' => $other->id, 'source_name' => 'X', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/save-transaction', ['clientId' => $c, 'sourceId' => $sid, 'type' => 'Credit', 'amount' => 10, 'date' => now()->toDateString()])
            ->assertSessionHasErrors('sourceId');
    }

    public function test_add_form_preselects_client_from_link(): void
    {
        $c = $this->client('Rahim');
        $this->get('/transaction-creation?client='.$c)->assertOk()->assertSee('value="'.$c.'" data-balance="0" selected', false);
    }

    public function test_transaction_list_filters_by_date_client_and_type(): void
    {
        $a = $this->client('Alpha');
        $b = $this->client('Beta');
        $this->post('/save-transaction', ['clientId' => $a, 'type' => 'Credit', 'amount' => 1000, 'date' => now()->toDateString()]);
        $this->post('/save-transaction', ['clientId' => $b, 'type' => 'Debit', 'amount' => 4567, 'date' => now()->toDateString()]);
        $this->post('/save-transaction', ['clientId' => $a, 'type' => 'Debit', 'amount' => 30, 'date' => now()->subMonths(2)->toDateString()]);

        $this->get('/transaction-list')->assertOk()->assertSee('1,000')->assertSee('4,567')->assertDontSee('>30<', false);   // this month by default
        $this->get('/transaction-list?range=all')->assertSee('>30<', false);
        $this->get('/transaction-list?range=all&client='.$a)->assertSee('1,000')->assertSee('>30<', false)->assertDontSee('4,567');
        $this->get('/transaction-list?range=all&type=Debit')->assertDontSee('1,000')->assertSee('4,567');
    }

    public function test_edit_redirects_back_to_list(): void
    {
        $c = $this->client('Rahim');
        $this->post('/save-transaction', ['clientId' => $c, 'type' => 'Credit', 'amount' => 10, 'date' => now()->toDateString()]);
        $id = DB::table('transactions')->value('id');
        $this->get('/transaction-edit/'.$id)->assertOk()->assertSee('Edit transaction #'.$id);
        $this->post('/save-transaction', ['itemId' => $id, 'clientId' => $c, 'type' => 'Debit', 'amount' => 10, 'date' => now()->toDateString()])
            ->assertRedirect(route('transactionList'));
    }
}
