<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Profile photo and business logo are served by the app, without storage:link. */
class MediaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::create(['name' => 'a', 'email' => 'a@a.a', 'password' => Hash::make('password123'), 'role' => 'superAdmin']);
        $biz = Business::create(['name' => 'B', 'slug' => 'b']);
        $this->user->businesses()->attach($biz->id, ['role' => 'owner']);
        $this->actingAs($this->user)->withSession(['business_id' => $biz->id]);
        session(['business_id' => $biz->id]);
    }

    public function test_uploaded_photo_shows_in_top_bar_and_is_served(): void
    {
        $this->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)])->assertSessionHas('success');
        $path = $this->user->fresh()->avatar;
        Storage::disk('public')->assertExists($path);

        $url = route('media.show', ['path' => $path]);
        $this->get('/profile')->assertOk()->assertSee($url, false);
        $this->get($url)->assertOk();
    }

    public function test_business_logo_is_served(): void
    {
        $this->post('/settings', ['site_name' => 'Cash Manager', 'sidebar_logo' => UploadedFile::fake()->image('logo.png', 120, 120)])->assertSessionHasNoErrors();
        $path = \App\Models\Config::get('sidebar_logo_path');
        $this->assertStringStartsWith('logos/', $path);
        $this->get('/settings')->assertOk()->assertSee(route('media.show', ['path' => $path]), false);
        $this->get(route('media.show', ['path' => $path]))->assertOk();
    }

    public function test_only_upload_folders_can_be_read(): void
    {
        Storage::disk('public')->put('other/secret.txt', 'x');
        $this->get('/media/other/secret.txt')->assertNotFound();
        $this->get('/media/avatars/missing.png')->assertNotFound();
        $this->get('/media/..%2F.env')->assertNotFound();
    }
}
