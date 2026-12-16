<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /** The home URL sends a visitor to setup (no users yet) or to sign in. */
    public function test_home_redirects_to_setup_or_sign_in(): void
    {
        $this->get('/')->assertRedirect(route('auth.register'));
        $this->get('/register')->assertOk()->assertSee('Create the admin account');
        $this->get('/login')->assertOk();
    }
}
