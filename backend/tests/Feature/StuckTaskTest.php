<?php

namespace Tests\Feature;

use App\Jobs\RunAiTask;
use App\Models\AiTask;
use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Regression tests for tasks that stayed "running" forever after the queue
 * worker was killed (queue:listen on Windows kills jobs after 60 seconds).
 */
class StuckTaskTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    private string $text;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini();
        $this->signIn();
        $this->text = str_repeat('We need a PHP Laravel backend developer, remote. ', 3);
    }

    public function test_a_running_task_left_by_a_dead_worker_is_reported_as_failed(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/jobs', ['text' => $this->text])->json('data.id');
        AiTask::find($id)->step(25, 'Extracting job details');

        // Still within the job timeout: keep waiting.
        $this->travel(AiTask::RUNNING_STALE_AFTER - 30)->seconds();
        $this->getJson("/api/tasks/{$id}")->assertJsonPath('data.status', 'running');

        // Well past it: the worker is gone.
        $this->travel(60)->seconds();
        $this->getJson("/api/tasks/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'The AI task stopped unexpectedly (the queue worker may have been closed). Please try again.');
    }

    public function test_a_task_that_never_starts_says_the_worker_is_not_running(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/jobs', ['text' => $this->text])->json('data.id');

        $this->travel(AiTask::QUEUED_STALE_AFTER + 5)->seconds();

        $this->getJson("/api/tasks/{$id}")
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'The AI task never started. Make sure the queue worker is running (php artisan queue:work), then try again.');
    }

    public function test_waiting_behind_a_slow_task_is_not_treated_as_stuck(): void
    {
        Queue::fake();
        $slow = $this->postJson('/api/jobs', ['text' => $this->text])->json('data.id');
        $waiting = $this->postJson('/api/jobs', ['text' => str_repeat('A React frontend engineer in our Lahore office. ', 3)])->json('data.id');

        // The single worker is busy with the first task for a long time.
        $this->travel(AiTask::QUEUED_STALE_AFTER + 30)->seconds();
        AiTask::find($slow)->step(25, 'Extracting job details');

        $this->getJson("/api/tasks/{$waiting}")->assertJsonPath('data.status', 'queued');

        // A task that finished a moment ago also proves the worker is alive.
        AiTask::find($slow)->update(['status' => 'done', 'progress' => 100, 'finished_at' => now()]);
        $this->travel(30)->seconds();
        $this->getJson("/api/tasks/{$waiting}")->assertJsonPath('data.status', 'queued');
    }

    public function test_retrying_after_a_stuck_task_starts_a_new_task(): void
    {
        Queue::fake();
        $stuck = $this->postJson('/api/jobs', ['text' => $this->text])->json('data.id');
        AiTask::find($stuck)->step(25, 'Extracting job details');

        // A quick second click still reuses the running task...
        $this->postJson('/api/jobs', ['text' => $this->text])->assertJsonPath('data.id', $stuck);

        // ...but once it is stuck, the retry must not hand back the dead task.
        $this->travel(AiTask::RUNNING_STALE_AFTER + 10)->seconds();
        $retry = $this->postJson('/api/jobs', ['text' => $this->text])->assertAccepted()->json('data.id');

        $this->assertNotSame($stuck, $retry);
        $this->assertSame('failed', AiTask::find($stuck)->status);
        $this->assertSame('queued', AiTask::find($retry)->status);
        Queue::assertPushed(RunAiTask::class, 2);
    }

    public function test_finished_tasks_are_never_touched(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/jobs', ['text' => $this->text])->json('data.id');
        app()->call([new RunAiTask(AiTask::find($id)), 'handle']);

        $this->travel(1)->hours();

        $this->getJson("/api/tasks/{$id}")->assertJsonPath('data.status', 'done');
    }

    public function test_gemini_gives_up_within_its_time_budget(): void
    {
        config(['services.gemini.time_budget' => 8, 'services.gemini.fallback_models' => 'spare-model']);

        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['error' => ['message' => 'high demand']], 503)]);

        $started = microtime(true);

        try {
            app(GeminiService::class)->generateText('hello');
            $this->fail('Expected Gemini to give up.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Gemini is busy right now (all models tried). Please try again in a minute.', $e->getMessage());
        }

        // Never longer than the budget, so the queue job (200s) is never killed first.
        $this->assertLessThan(8, microtime(true) - $started);
    }

    public function test_job_and_queue_timeouts_leave_room_for_the_gemini_budget(): void
    {
        $job = new RunAiTask(new AiTask);

        $this->assertGreaterThan(config('services.gemini.time_budget'), $job->timeout);
        $this->assertGreaterThan($job->timeout, config('queue.connections.database.retry_after'));
        $this->assertGreaterThan($job->timeout, AiTask::RUNNING_STALE_AFTER);
    }
}
