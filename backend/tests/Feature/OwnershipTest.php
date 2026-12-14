<?php

namespace Tests\Feature;

use App\Models\AiTask;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/** One user must never see or change another user's data. */
class OwnershipTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    public function test_users_only_see_their_own_data(): void
    {
        $this->fakeGemini();
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $job = JobPost::create(['user_id' => $alice->id, 'title' => 'Alice job', 'raw_text' => 'x', 'embedding' => [1, 0, 0]]);
        $application = $job->application()->create(['status' => 'saved']);
        $resume = Resume::create(['user_id' => $alice->id, 'file_name' => 'a.pdf', 'file_path' => 'a.pdf', 'parsed' => ['name' => 'Alice', 'skills' => []], 'is_active' => true]);
        $task = AiTask::create(['user_id' => $alice->id, 'type' => 'analyze', 'status' => 'done']);

        $this->signIn($bob);

        $this->getJson('/api/jobs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/stats')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/resume')->assertOk()->assertJsonPath('data', null);
        $this->getJson('/api/jobs/search?q=laravel')->assertOk()->assertJsonCount(0, 'data');

        $this->getJson("/api/jobs/{$job->id}")->assertNotFound();
        $this->deleteJson("/api/jobs/{$job->id}")->assertNotFound();
        $this->postJson("/api/jobs/{$job->id}/analyze")->assertNotFound();
        $this->patchJson("/api/applications/{$application->id}", ['status' => 'offer'])->assertNotFound();
        $this->putJson("/api/resume/{$resume->id}", ['parsed' => ['name' => 'Hacked', 'skills' => []]])->assertNotFound();
        $this->getJson("/api/tasks/{$task->id}")->assertNotFound();

        $this->assertSame('saved', $application->fresh()->status);
        $this->assertSame('Alice', $resume->fresh()->parsed['name']);

        $this->signIn($alice);
        $this->getJson('/api/jobs')->assertOk()->assertJsonCount(1, 'data');
    }
}
