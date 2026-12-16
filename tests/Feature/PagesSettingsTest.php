<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Rebuilt users, businesses, settings and profile pages. */
class PagesSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $biz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Owner', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $this->biz = Business::create(['name' => 'Shop', 'slug' => 'shop']);
        $this->admin->businesses()->attach($this->biz->id, ['role' => 'owner']);
        $this->actingAs($this->admin)->withSession(['business_id' => $this->biz->id]);
    }

    public function test_new_user_gets_access_to_chosen_business_and_can_open_it(): void
    {
        $this->get('/admin/users/create')->assertOk()->assertSee('What they can do');
        $this->post('/admin/users', [
            'name' => 'Cashier', 'email' => 'c@c.c', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'role' => 'cashier', 'permissions' => ['transactions.view', 'transactions.create'], 'businesses' => [$this->biz->id],
        ])->assertRedirect(route('admin.users.index'));
        $u = User::where('email', 'c@c.c')->first();
        $this->assertDatabaseHas('business_user', ['user_id' => $u->id, 'business_id' => $this->biz->id, 'role' => 'member']);

        $this->actingAs($u)->withSession([])->get('/transaction-list')->assertOk();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_unknown_role_and_bad_permission_are_rejected(): void
    {
        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@x.x', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'king'])
            ->assertSessionHasErrors('role');
        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@x.x', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'cashier', 'permissions' => ['everything']])
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_general_admin_cannot_create_super_admin_or_edit_one(): void
    {
        $ga = User::create(['name' => 'GA', 'email' => 'g@g.g', 'password' => Hash::make('password123'), 'role' => 'general admin', 'permissions' => ['admin.users', 'transactions.view']]);
        $ga->businesses()->attach($this->biz->id, ['role' => 'member']);
        $this->actingAs($ga)->withSession(['business_id' => $this->biz->id]);
        $this->get('/admin/users')->assertOk();
        $this->post('/admin/users', ['name' => 'Boss', 'email' => 'b@b.b', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'superAdmin'])
            ->assertSessionHasErrors('role');
        $this->get('/admin/users/'.$this->admin->id.'/edit')->assertForbidden();
    }

    public function test_cannot_delete_yourself_or_last_super_admin(): void
    {
        $this->delete('/admin/users/'.$this->admin->id)->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_business_delete_needs_typed_name_and_removes_its_data(): void
    {
        $other = Business::create(['name' => 'Second', 'slug' => 'second']);
        $this->admin->businesses()->attach($other->id, ['role' => 'owner']);
        $this->withSession(['business_id' => $other->id]);
        $this->post('/save-client', ['fullName' => 'C', 'clientOpBalance' => 0, 'registerDate' => '2026-12-01']);
        $this->post('/mobile-banking/accounts', ['number' => '017']);
        $this->assertSame(1, DB::table('client_creations')->where('business_id', $other->id)->count());

        $this->get('/businesses?delete='.$other->id)->assertOk()->assertSee('Type');
        $this->delete('/businesses', ['business_id' => $other->id, 'confirm_name' => 'wrong'])->assertSessionHasErrors('confirm_name');
        $this->assertDatabaseHas('businesses', ['id' => $other->id]);

        $this->delete('/businesses', ['business_id' => $other->id, 'confirm_name' => 'Second'])->assertRedirect(route('business.index'));
        $this->assertDatabaseMissing('businesses', ['id' => $other->id]);
        $this->assertSame(0, DB::table('client_creations')->where('business_id', $other->id)->count());
        $this->assertSame(0, DB::table('mobile_accounts')->where('business_id', $other->id)->count());
        $this->assertDatabaseHas('businesses', ['id' => $this->biz->id]);
    }

    public function test_business_rename_and_pages_render(): void
    {
        $this->patch('/businesses', ['business_id' => $this->biz->id, 'name' => 'Shop Two'])->assertSessionHas('success');
        $this->assertDatabaseHas('businesses', ['id' => $this->biz->id, 'name' => 'Shop Two']);
        $this->get('/businesses')->assertOk()->assertSee('Shop Two')->assertSee('Open now');
        $this->get('/settings')->assertOk()->assertSee('Top bar logo');
        $this->get('/profile')->assertOk()->assertSee('Change password');
    }

    public function test_profile_password_needs_current_and_eight_chars(): void
    {
        $this->post('/profile/password', ['current_password' => 'nope', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])->assertSessionHasErrors('current_password');
        $this->post('/profile/password', ['current_password' => 'password123', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/profile/password', ['current_password' => 'password123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])->assertSessionHas('success');
    }
}
