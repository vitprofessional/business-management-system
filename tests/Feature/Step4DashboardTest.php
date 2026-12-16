<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Step 4: icon-tile home, module pages, menu built from config/modules.php. */
class Step4DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'superAdmin', array $perms = []): array
    {
        $u = User::create(['name' => 'U'.uniqid(), 'email' => uniqid().'@a.a', 'password' => Hash::make('password123'), 'role' => $role, 'permissions' => $perms]);
        $b = Business::create(['name' => 'Biz '.uniqid(), 'slug' => uniqid()]);
        $u->businesses()->attach($b->id, ['role' => 'owner']);
        return [$u, $b];
    }

    public function test_home_shows_tiles_and_capital_for_super_admin(): void
    {
        [$u, $b] = $this->user();
        $this->actingAs($u)->withSession(['business_id' => $b->id]);
        $this->post('/save-bank-account', ['account_name' => 'DBBL', 'currentBalance' => 50000]);

        $r = $this->get('/dashboard')->assertOk();
        $r->assertSee('Quick access')->assertSee('Modules')->assertSee('Total capital')->assertSee('50,000');
        $r->assertSee(route('module', 'bank'), false);
    }

    public function test_limited_user_sees_only_allowed_tiles_and_no_money_figures(): void
    {
        [$u, $b] = $this->user('user', ['clients.manage']);
        $this->actingAs($u)->withSession(['business_id' => $b->id]);

        $r = $this->get('/dashboard')->assertOk();
        $r->assertSee('Clients')->assertDontSee('Total capital');
        $r->assertDontSee(route('module', 'bank'), false);
        $this->get('/module/clients')->assertOk()->assertSee('Client list')->assertDontSee('Add Transaction');
        $this->get('/module/bank')->assertNotFound();
    }

    public function test_client_figures_are_per_business(): void
    {
        [$u, $b] = $this->user();
        $other = Business::create(['name' => 'Other', 'slug' => 'other']);
        $u->businesses()->attach($other->id, ['role' => 'owner']);

        $this->actingAs($u)->withSession(['business_id' => $other->id]);
        $this->post('/save-client', ['fullName' => 'Elsewhere', 'clientOpBalance' => 777000, 'registerDate' => '2026-12-01']);

        $this->withSession(['business_id' => $b->id]);
        $this->post('/save-client', ['fullName' => 'Here', 'clientOpBalance' => 1200, 'registerDate' => '2026-12-01']);

        $this->get('/dashboard')->assertOk()->assertSee('1,200')->assertDontSee('7,77,000')->assertDontSee('777,000');
    }

    public function test_breadcrumb_and_page_header_come_from_the_module_list(): void
    {
        [$u, $b] = $this->user();
        $this->actingAs($u)->withSession(['business_id' => $b->id]);
        $this->get('/client-creation')->assertOk()->assertSee('Clients &amp; Transactions', false)->assertSee('Search menu');
    }

    public function test_every_module_route_exists(): void
    {
        foreach (config('modules') as $module) {
            foreach ($module['items'] as $item) {
                $this->assertTrue(\Illuminate\Support\Facades\Route::has($item['route']), $item['route'].' is missing');
            }
        }
    }
}
