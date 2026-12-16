<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Rebuilt client / bank statements and Capital account. */
class PagesReportsTest extends TestCase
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

    protected function clientWithTxns(): int
    {
        $this->post('/save-client', ['fullName' => 'Rahim', 'clientOpBalance' => 1000, 'registerDate' => '2026-11-01']);
        $cid = (int) DB::table('client_creations')->value('id');
        $this->post('/save-transaction', ['clientId' => $cid, 'type' => 'Credit', 'amount' => 500, 'date' => '2026-11-10', 'description' => 'Old credit']);
        $this->post('/save-transaction', ['clientId' => $cid, 'type' => 'Debit', 'amount' => 200, 'date' => '2026-12-05', 'description' => 'Paid cash']);
        $this->post('/save-transaction', ['clientId' => $cid, 'type' => 'Credit', 'amount' => 75, 'date' => '2026-12-06', 'description' => 'Goods']);
        return $cid;
    }

    public function test_client_statement_runs_oldest_first_with_correct_running_balance(): void
    {
        $cid = $this->clientWithTxns();
        $res = $this->get('/reports/client-transaction?client_id='.$cid)->assertOk();
        $s = $res->viewData('statement');
        $this->assertEquals(1000, $s['openingBalance']);
        $this->assertSame(['Old credit', 'Paid cash', 'Goods'], array_column($s['rows'], 'description'));
        $this->assertSame([1500.0, 1300.0, 1375.0], array_column($s['rows'], 'balance'));
        $this->assertEquals(1375, $s['closingBalance']);
        $this->assertEquals(1375, DB::table('client_balances')->where('client_id', $cid)->value('balance'));
        $res->assertSee('you owe the client');
    }

    public function test_client_statement_custom_range_has_right_opening_and_old_links_work(): void
    {
        $cid = $this->clientWithTxns();
        $s = $this->get('/reports/client-transaction?client_id='.$cid.'&range=custom&from=2026-12-01&to=2026-12-31')->assertOk()->viewData('statement');
        $this->assertEquals(1500, $s['openingBalance']);
        $this->assertCount(2, $s['rows']);
        $this->assertEquals(1375, $s['closingBalance']);

        // old style link: one day
        $s = $this->get('/reports/client-transaction?client_id='.$cid.'&report_type=daily&date=2026-12-05')->assertOk()->viewData('statement');
        $this->assertCount(1, $s['rows']);
        $this->assertEquals(1300, $s['closingBalance']);
    }

    public function test_all_clients_summary_and_csv(): void
    {
        $cid = $this->clientWithTxns();
        $this->post('/save-client', ['fullName' => 'Karim', 'clientOpBalance' => -300, 'registerDate' => '2026-11-01']);
        $sum = $this->get('/reports/client-transaction?range=custom&from=2026-12-01&to=2026-12-31')->assertOk()->viewData('summary');
        $rahim = $sum->firstWhere('id', $cid);
        $this->assertEquals(1500, $rahim->opening);
        $this->assertEquals(75, $rahim->credit);
        $this->assertEquals(200, $rahim->debit);
        $this->assertEquals(1375, $rahim->closing);
        $this->assertEquals(-300, $sum->firstWhere('client_name', 'Karim')->closing);

        $csv = $this->get('/reports/client-transaction/export?client_id='.$cid)->assertOk()->streamedContent();
        $this->assertStringContainsString('Paid cash', $csv);
        $this->assertStringContainsString('1375.00', $csv);

        $pdf = $this->get('/reports/client-transaction/pdf?client_id='.$cid.'&range=month');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_bank_statement_and_summary(): void
    {
        $this->post('/save-bank-account', ['account_name' => 'DBBL', 'currentBalance' => 10000]);
        $aid = (int) DB::table('bank_accounts')->value('id');
        $this->post('/save-bank-transaction', ['bank_account_id' => $aid, 'type' => 'Credit', 'amount' => 2500, 'date' => '2026-12-01', 'description' => 'Deposit']);
        $this->post('/save-bank-transaction', ['bank_account_id' => $aid, 'type' => 'Debit', 'amount' => 700, 'date' => '2026-12-03', 'description' => 'Cheque']);

        $s = $this->get('/reports/bank-transaction?account_id='.$aid)->assertOk()->assertSee('Cheque')->viewData('statement');
        $this->assertSame([12500.0, 11800.0], array_column($s['rows'], 'balance'));
        $this->assertEquals(11800, $s['closingBalance']);

        $s = $this->get('/reports/bank-transaction?account_id='.$aid.'&range=custom&from=2026-12-02&to=2026-12-31')->viewData('statement');
        $this->assertEquals(12500, $s['openingBalance']);

        $sum = $this->get('/reports/bank-transaction')->assertOk()->viewData('summary');
        $this->assertEquals(11800, $sum->first()->closing);
        $this->get('/reports/bank-transaction/export?account_id='.$aid)->assertOk();
    }

    public function test_capital_page_shows_breakdown(): void
    {
        $this->clientWithTxns();
        $this->post('/save-bank-account', ['account_name' => 'DBBL', 'currentBalance' => 10000]);
        $this->get('/reports/capital-account')->assertOk()
            ->assertSee('How Capital is worked out')->assertSee('Rahim')->assertSee('DBBL')
            ->assertViewHas('capitalTotal', 10000 - 1375);
    }

    public function test_other_business_client_is_hidden(): void
    {
        $other = Business::create(['name' => 'X', 'slug' => 'x']);
        $id = DB::table('client_creations')->insertGetId(['business_id' => $other->id, 'client_name' => 'Hidden']);
        $this->get('/reports/client-transaction?client_id='.$id)->assertNotFound();
    }
}
