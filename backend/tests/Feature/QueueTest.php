<?php

namespace Tests\Feature;

use App\Jobs\RunAiTask;
use App\Models\AiTask;
use App\Models\JobPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class QueueTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini();
        $this->signIn();
    }

    public function test_ai_request_returns_immediately_and_runs_in_the_queue(): void
    {
        Queue::fake();

        $text = str_repeat('We need a PHP Laravel backend developer, remote. ', 3);

        $id = $this->postJson('/api/jobs', ['text' => $text])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.progress', 0)
            ->json('data.id');

        Queue::assertPushed(RunAiTask::class, fn (RunAiTask $job) => $job->task->id === $id);
        $this->assertSame(0, JobPost::count());

        // A double click while it is still queued reuses the same task.
        $this->postJson('/api/jobs', ['text' => $text])->assertAccepted()->assertJsonPath('data.id', $id);
        Queue::assertPushed(RunAiTask::class, 1);

        // A different job post is a new task.
        $this->postJson('/api/jobs', ['text' => str_repeat('A React frontend engineer in our Lahore office. ', 3)])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued');
        Queue::assertPushed(RunAiTask::class, 2);

        // The worker picks it up.
        app()->call([new RunAiTask(AiTask::find($id)), 'handle']);

        $this->getJson("/api/tasks/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.result.job.title', 'Backend Developer');

        $this->assertSame(1, JobPost::count());
    }

    public function test_job_deleted_before_the_worker_runs_fails_cleanly(): void
    {
        Queue::fake();

        $this->post('/api/resume', ['file' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json']);
        app()->call([new RunAiTask(AiTask::first()), 'handle']);

        $job = JobPost::create(['user_id' => auth()->id(), 'title' => 'Dev', 'raw_text' => 'x']);
        $id = $this->postJson("/api/jobs/{$job->id}/analyze")->assertAccepted()->json('data.id');
        $job->delete();

        app()->call([new RunAiTask(AiTask::find($id)), 'handle']);

        $this->getJson("/api/tasks/{$id}")
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'This job was deleted.');
    }
}
