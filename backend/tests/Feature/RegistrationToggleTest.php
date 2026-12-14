<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationToggleTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'name' => 'New Person',
        'email' => 'new@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ];

    public function test_sign_ups_can_be_closed_but_login_still_works(): void
    {
        User::factory()->create(['email' => 'owner@example.com', 'password' => 'owner-password']);
        config(['services.registration_open' => false]);

        $this->postJson('/api/register', $this->form)
            ->assertForbidden()
            ->assertJsonPath('message', 'New sign-ups are closed on this server.');
        $this->assertSame(1, User::count());

        $this->postJson('/api/login', ['email' => 'owner@example.com', 'password' => 'owner-password'])->assertOk();
    }

    public function test_sign_ups_are_open_by_default(): void
    {
        $this->postJson('/api/register', $this->form)->assertCreated();
    }
}
