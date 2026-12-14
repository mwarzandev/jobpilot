<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    public function test_ai_endpoints_are_rate_limited_per_user(): void
    {
        Queue::fake();
        config(['services.jobpilot.ai_per_minute' => 3]);
        $this->fakeGemini();
        $this->signIn();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/jobs', ['text' => str_repeat("Job number {$i} for a PHP developer. ", 3)])->assertAccepted();
        }

        $this->postJson('/api/jobs', ['text' => str_repeat('One more PHP developer job. ', 3)])
            ->assertTooManyRequests()
            ->assertJsonStructure(['message', 'retry_after'])
            ->assertHeader('Retry-After');

        // Other users have their own limit.
        $this->signIn(User::factory()->create());
        $this->postJson('/api/jobs', ['text' => str_repeat('Another user PHP developer job. ', 3)])->assertAccepted();
    }

    public function test_reading_data_is_not_rate_limited_by_the_ai_limit(): void
    {
        config(['services.jobpilot.ai_per_minute' => 1]);
        $this->fakeGemini();
        $this->signIn();

        for ($i = 0; $i < 5; $i++) {
            $this->getJson('/api/jobs')->assertOk();
        }
    }
}
