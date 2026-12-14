<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_is_closed_without_login(): void
    {
        foreach (['/api/jobs', '/api/resume', '/api/stats', '/api/me', '/api/jobs/search?q=x'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        $this->postJson('/api/jobs', ['text' => str_repeat('x', 60)])->assertUnauthorized();
    }

    public function test_register_login_me_logout(): void
    {
        $token = $this->postJson('/api/register', [
            'name' => 'Warzan',
            'email' => 'warzan@example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'warzan@example.com')
            ->assertJsonMissingPath('data.user.password')
            ->json('data.token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.name', 'Warzan');

        $login = $this->postJson('/api/login', ['email' => 'warzan@example.com', 'password' => 'secret-pass'])
            ->assertOk()
            ->json('data.token');

        // Laravel keeps the resolved user between test requests; reset it like a new HTTP request would.
        $this->app['auth']->forgetGuards();
        $this->withToken($login)->postJson('/api/logout')->assertNoContent();
        $this->assertSame(1, PersonalAccessToken::count()); // the register token is still there

        // The token used to log out no longer works.
        $this->app['auth']->forgetGuards();
        $this->withToken($login)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'nope-nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_register_validates_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'x@example.com', 'password' => 'wrong-pass']);
        }

        $this->postJson('/api/login', ['email' => 'x@example.com', 'password' => 'wrong-pass'])->assertTooManyRequests();
    }
}
