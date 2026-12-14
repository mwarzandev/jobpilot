<?php

namespace App\Jobs;

use App\Models\AiTask;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Resume;
use App\Services\AiTaskException;
use App\Services\ExperienceCalculator;
use App\Services\GeminiService;
use App\Services\JobAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Runs one slow Gemini request in the background so the HTTP request returns at once.
 * Progress is written to the ai_tasks row, which the frontend polls.
 */
class RunAiTask implements ShouldQueue
{
    use Queueable;

    /** GeminiService already retries busy models, so one attempt here is enough. */
    public int $tries = 1;

    /**
     * GeminiService stops after its time budget (150s), so this is only a safety net.
     * Run the worker with a matching timeout: php artisan queue:work --timeout=200
     */
    public int $timeout = 200;

    public function __construct(public AiTask $task) {}

    public function handle(JobAssistant $ai, GeminiService $gemini, ExperienceCalculator $experience): void
    {
        $task = $this->task->fresh();

        if (! $task || $task->isFinished()) {
            return;
        }

        $task->update(['status' => 'running', 'progress' => 5, 'started_at' => now(), 'message' => 'Starting']);

        try {
            $result = match ($task->type) {
                'parse_resume' => $this->parseResume($task, $ai, $experience),
                'parse_job' => $this->parseJob($task, $ai, $gemini),
                'analyze' => $this->analyze($task, $ai),
                'cover_letter' => $this->coverLetter($task, $ai),
                'interview_questions' => $this->interviewQuestions($task, $ai),
                default => throw new RuntimeException("Unknown task type {$task->type}"),
            };

            $task->update([
                'status' => 'done',
                'progress' => 100,
                'message' => 'Done',
                'result' => $result,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $this->markFailed($task, $e);
        }
    }

    /** Called by Laravel when the job dies outside handle() (timeout, worker killed). */
    public function failed(?Throwable $e): void
    {
        $this->markFailed($this->task->fresh() ?? $this->task, $e);
    }

    private function markFailed(AiTask $task, ?Throwable $e): void
    {
        if ($e) {
            Log::warning('AI task failed', ['task' => $task->id, 'type' => $task->type, 'error' => $e->getMessage()]);
        }

        $task->update([
            'status' => 'failed',
            'message' => 'Failed',
            'error' => self::friendlyError($e),
            'finished_at' => now(),
        ]);
    }

    /** Only show messages we wrote ourselves; hide stack-trace style internals. */
    public static function friendlyError(?Throwable $e): string
    {
        $message = $e?->getMessage() ?? '';

        if ($e instanceof AiTaskException || ($e instanceof RuntimeException && str_contains(strtolower($message), 'gemini'))) {
            return $message;
        }

        if (str_contains(strtolower($message), 'timed out') || str_contains($message, 'MaxAttemptsExceeded')) {
            return 'The AI took too long to answer. Please try again.';
        }

        return 'Something went wrong while talking to the AI. Please try again.';
    }

    // ---------------------------------------------------------------- task types

    private function parseResume(AiTask $task, JobAssistant $ai, ExperienceCalculator $experience): array
    {
        $path = $task->input['path'];

        $task->step(20, 'Reading your resume with Gemini');
        $parsed = $ai->parseResume(Storage::get($path), 'application/pdf');

        $task->step(85, 'Calculating years of experience');
        $parsed = self::withCalculatedExperience($parsed, $experience);

        $resume = DB::transaction(function () use ($task, $path, $parsed) {
            Resume::where('user_id', $task->user_id)->update(['is_active' => false]);

            return Resume::create([
                'user_id' => $task->user_id,
                'file_name' => $task->input['file_name'],
                'file_path' => $path,
                'parsed' => $parsed,
                'is_active' => true,
            ]);
        });

        $task->update(['subject_type' => 'resume', 'subject_id' => $resume->id]);

        return ['resume' => $resume->toArray()];
    }

    private function parseJob(AiTask $task, JobAssistant $ai, GeminiService $gemini): array
    {
        $text = $task->input['text'];

        $task->step(20, 'Extracting job details');
        $parsed = $ai->parseJobPost($text);

        $job = new JobPost([
            ...collect($parsed)->only([
                'title', 'company', 'location', 'work_mode', 'employment_type',
                'salary', 'experience_required', 'skills', 'summary', 'contact_email',
            ])->all(),
            'user_id' => $task->user_id,
            'source_url' => $task->input['url'] ?? null,
            'raw_text' => $text,
        ]);

        $task->step(70, 'Creating search embedding');
        $job->embedding = $gemini->embed($job->searchableText());

        DB::transaction(function () use ($job) {
            $job->save();
            $job->application()->create(['status' => 'saved']);
        });

        $task->update(['subject_type' => 'job_post', 'subject_id' => $job->id]);

        return ['job' => $job->load('application')->toArray()];
    }

    private function analyze(AiTask $task, JobAssistant $ai): array
    {
        [$job, $resume] = $this->jobAndResume($task);

        $task->step(25, 'Comparing your resume with the job');
        $report = $ai->analyzeMatch($resume->parsed, $job);

        $application = $this->applicationFor($job, $resume);
        $application->update([
            'match_score' => max(0, min(100, (int) ($report['score'] ?? 0))),
            'match_report' => $report,
        ]);

        return ['application' => $application->fresh()->toArray()];
    }

    private function coverLetter(AiTask $task, JobAssistant $ai): array
    {
        [$job, $resume] = $this->jobAndResume($task);

        $task->step(25, 'Writing your cover letter');
        $letter = $ai->coverLetter(
            $resume->parsed,
            $job,
            $task->input['tone'] ?? 'professional',
            $task->input['length'] ?? 'medium',
        );

        $application = $this->applicationFor($job, $resume);
        $application->update(['cover_letter' => $letter]);

        return ['application' => $application->fresh()->toArray()];
    }

    private function interviewQuestions(AiTask $task, JobAssistant $ai): array
    {
        [$job, $resume] = $this->jobAndResume($task);

        $task->step(25, 'Preparing interview questions');
        $questions = $ai->interviewQuestions($resume->parsed, $job);

        $application = $this->applicationFor($job, $resume);
        $application->update(['interview_questions' => $questions]);

        return ['application' => $application->fresh()->toArray()];
    }

    // ---------------------------------------------------------------- helpers

    /** Replace the AI's guess with the number worked out from the dates, when possible. */
    public static function withCalculatedExperience(array $parsed, ExperienceCalculator $calculator): array
    {
        $years = $calculator->totalYears($parsed['experience'] ?? []);

        if ($years !== null) {
            $parsed['total_experience_years'] = $years;
            $parsed['experience_source'] = 'calculated';
        } else {
            $parsed['experience_source'] = 'ai';
        }

        return $parsed;
    }

    /** @return array{0: JobPost, 1: Resume} */
    private function jobAndResume(AiTask $task): array
    {
        $job = JobPost::where('user_id', $task->user_id)->find($task->subject_id);
        $resume = Resume::where('user_id', $task->user_id)->find($task->input['resume_id'] ?? null);

        if (! $job) {
            throw new AiTaskException('This job was deleted.');
        }

        if (! $resume?->parsed) {
            throw new AiTaskException('Upload your resume first.');
        }

        $task->step(10, 'Loading job and resume');

        return [$job, $resume];
    }

    private function applicationFor(JobPost $job, Resume $resume): Application
    {
        $application = Application::firstOrCreate(
            ['job_post_id' => $job->id],
            ['status' => 'saved'],
        );

        // Remember which resume version the AI content was based on.
        $application->update(['resume_id' => $resume->id]);

        return $application;
    }
}
