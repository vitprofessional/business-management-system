<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Rebuilt Sources and Bank pages. */
class PagesBankTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $b = Business::create(['name' => 'B', 'slug' => 'b']);
        $u->businesses()->attach($b->id, ['role' => 'owner']);
        $this->actingAs($u)->withSession(['business_id' => $b->id]);
    }

    public function test_source_name_is_required_and_unique(): void
    {
        $this->post('/save-source', ['sourceName' => ''])->assertSessionHasErrors('sourceName');
        $this->post('/save-source', ['sourceName' => 'Shop'])->assertRedirect(route('sourceView'));
        $this->post('/save-source', ['sourceName' => 'Shop'])->assertSessionHasErrors('sourceName');
        $this->assertSame(1, DB::table('sources')->count());
    }

    public function test_used_source_cannot_be_deleted(): void
    {
        $this->post('/save-source', ['sourceName' => 'Shop']);
        $sid = DB::table('sources')->value('id');
        $this->post('/save-client', ['fullName' => 'C', 'clientOpBalance' => 0, 'registerDate' => '2026-12-01']);
        $cid = DB::table('client_creations')->value('id');
        $this->post('/save-transaction', ['clientId' => $cid, 'sourceId' => $sid, 'type' => 'Credit', 'amount' => 5, 'date' => now()->toDateString()]);
        $this->delete('/delete-source/'.$sid)->assertSessionHas('error');
        $this->assertDatabaseHas('sources', ['id' => $sid]);
        $this->get('/source')->assertOk()->assertSee('Shop');
    }

    public function test_bank_with_accounts_cannot_be_deleted_and_account_without_bank_is_listed(): void
    {
        $this->post('/save-bank-manage', ['bankName' => 'DBBL'])->assertRedirect(route('bankManageView'));
        $bid = DB::table('bank_manages')->value('id');
        $this->post('/save-bank-account', ['account_name' => 'With bank', 'bankManageId' => $bid, 'currentBalance' => 100]);
        $this->post('/save-bank-account', ['account_name' => 'No bank', 'accountNumber' => '0012345', 'currentBalance' => 50]);

        $this->delete('/delete-bank-manage/'.$bid)->assertSessionHas('error');
        $this->assertDatabaseHas('bank_manages', ['id' => $bid]);

        // the old list used an inner join and hid accounts without a bank
        $this->get('/bank-account-creation')->assertOk()->assertSee('With bank')->assertSee('No bank')->assertSee('0012345')->assertSee('৳ 150', false);
    }

    public function test_bank_transaction_rejects_negative_amount_and_list_filters(): void
    {
        $this->post('/save-bank-account', ['account_name' => 'A1', 'currentBalance' => 0]);
        $this->post('/save-bank-account', ['account_name' => 'A2', 'currentBalance' => 0]);
        [$a1, $a2] = DB::table('bank_accounts')->orderBy('id')->pluck('id')->all();

        $this->post('/save-bank-transaction', ['bank_account_id' => $a1, 'type' => 'Credit', 'amount' => -5, 'date' => now()->toDateString()])->assertSessionHasErrors('amount');
        $this->post('/save-bank-transaction', ['bank_account_id' => $a1, 'type' => 'Credit', 'amount' => 1234, 'date' => now()->toDateString()])->assertRedirect(route('bankTransactionCreation'));
        $this->post('/save-bank-transaction', ['bank_account_id' => $a2, 'type' => 'Debit', 'amount' => 5678, 'date' => now()->toDateString()]);

        $this->get('/bank-transaction-list')->assertOk()->assertSee('1,234')->assertSee('5,678');
        $this->get('/bank-transaction-list?account='.$a1)->assertSee('1,234')->assertDontSee('5,678');
        $this->get('/bank-transaction-list?type=Debit')->assertDontSee('1,234')->assertSee('5,678');
        $this->get('/bank-transaction?account='.$a2)->assertOk()->assertSee('value="'.$a2.'" data-balance="-5678" selected', false);
    }
}
