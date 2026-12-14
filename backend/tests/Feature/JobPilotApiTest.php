<?php

namespace Tests\Feature;

use App\Models\JobPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Runs the whole flow with Gemini faked. The queue is "sync" in tests, so every
 * AI task has already finished when the 202 response comes back.
 */
class JobPilotApiTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini();
        $this->signIn();
    }

    public function test_full_flow(): void
    {
        // 1. Resume upload -> AI task -> parsed resume
        $this->postJson('/api/jobs/1/analyze')->assertNotFound();

        $task = $this->post('/api/resume', [
            'file' => UploadedFile::fake()->create('cv.pdf', 40, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('data.type', 'parse_resume')
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.progress', 100)
            ->assertJsonMissingPath('data.input');

        $task->assertJsonPath('data.result.resume.parsed.name', 'Muhammad Warzan');
        $this->getJson('/api/tasks/'.$task->json('data.id'))->assertOk()->assertJsonPath('data.status', 'done');
        $this->getJson('/api/resume')->assertOk()->assertJsonPath('data.parsed.name', 'Muhammad Warzan');

        // 2. Paste two jobs -> AI extracts fields + embedding
        $backend = $this->postJson('/api/jobs', ['text' => str_repeat('We need a PHP Laravel backend developer, remote. ', 3)])
            ->assertAccepted()
            ->assertJsonPath('data.result.job.title', 'Backend Developer')
            ->assertJsonPath('data.result.job.application.status', 'saved')
            ->assertJsonMissingPath('data.result.job.embedding');

        $this->postJson('/api/jobs', ['text' => str_repeat('Join us as a React frontend engineer in our office. ', 3)])
            ->assertAccepted();

        $jobId = $backend->json('data.result.job.id');

        // 3. Smart search ranks by meaning
        $search = $this->getJson('/api/jobs/search?q=remote laravel jobs')->assertOk();
        $this->assertSame('Backend Developer', $search->json('data.0.title'));
        $this->assertGreaterThan($search->json('data.1.similarity'), $search->json('data.0.similarity'));

        // 4. Content generation
        $this->postJson("/api/jobs/{$jobId}/analyze")->assertAccepted()
            ->assertJsonPath('data.result.application.match_score', 82)
            ->assertJsonPath('data.result.application.match_report.missing_skills.0', 'Redis');

        $this->postJson("/api/jobs/{$jobId}/cover-letter", ['tone' => 'friendly', 'length' => 'short'])->assertAccepted()
            ->assertJsonPath('data.result.application.cover_letter', "Dear Hiring Team,\n\nLetter body.\n\nBest regards,\nMuhammad Warzan");

        $app = $this->postJson("/api/jobs/{$jobId}/interview-questions")->assertAccepted()
            ->assertJsonPath('data.result.application.interview_questions.0.category', 'technical');

        // 5. Tracker
        $this->patchJson('/api/applications/'.$app->json('data.result.application.id'), ['status' => 'applied'])
            ->assertOk()
            ->assertJsonPath('data.status', 'applied');

        $this->getJson('/api/stats')->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.by_status.applied', 1)
            ->assertJsonPath('data.average_match', 82);

        $this->getJson('/api/jobs?status=applied')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/jobs/{$jobId}")->assertNoContent();
        $this->assertSame(1, JobPost::count());
    }

    public function test_ai_features_need_a_resume(): void
    {
        $job = $this->postJson('/api/jobs', ['text' => str_repeat('PHP Laravel developer needed remote. ', 3)])
            ->json('data.result.job.id');

        $this->postJson("/api/jobs/{$job}/cover-letter")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('resume');
    }

    public function test_missing_api_key_marks_the_task_failed_with_a_clear_error(): void
    {
        config(['services.gemini.key' => null]);

        $this->postJson('/api/jobs', ['text' => str_repeat('PHP Laravel developer needed remote. ', 3)])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'GEMINI_API_KEY is not set in .env');

        $this->assertSame(0, JobPost::count());
    }

    public function test_search_without_api_key_gives_clear_error(): void
    {
        config(['services.gemini.key' => null]);

        $this->getJson('/api/jobs/search?q=laravel')
            ->assertStatus(502)
            ->assertJsonPath('message', 'GEMINI_API_KEY is not set in .env');
    }

    public function test_experience_years_come_from_the_dates_not_the_ai(): void
    {
        $this->post('/api/resume', ['file' => UploadedFile::fake()->create('cv.pdf', 40, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertAccepted()
            // Jan 2023-Dec 2024 (24 months) + Jul-Dec 2022 (6 months) = 2.5 years, AI said 1.5
            ->assertJsonPath('data.result.resume.parsed.total_experience_years', 2.5)
            ->assertJsonPath('data.result.resume.parsed.experience_source', 'calculated');
    }
}
