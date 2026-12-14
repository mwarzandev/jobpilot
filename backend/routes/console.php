<?php

use App\Models\AiTask;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use App\Services\GeminiService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Data created before login existed has no owner. Give it to one account:
 *   php artisan jobpilot:claim you@example.com
 */
Artisan::command('jobpilot:claim {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("No user with email {$email}. Register in the app first.");

        return 1;
    }

    $resumes = Resume::whereNull('user_id')->update(['user_id' => $user->id]);
    $jobs = JobPost::whereNull('user_id')->update(['user_id' => $user->id]);

    $this->info("Gave {$resumes} resume(s) and {$jobs} job(s) to {$user->email}.");
})->purpose('Assign resumes and jobs without an owner to a user');

/*
 * Rebuild every job's embedding, e.g. after changing GEMINI_EMBEDDING_DIMENSIONS or
 * moving to PostgreSQL + pgvector.
 */
Artisan::command('jobpilot:reembed', function (GeminiService $gemini) {
    $bar = $this->output->createProgressBar(JobPost::count());

    JobPost::query()->chunkById(50, function ($jobs) use ($gemini, $bar) {
        foreach ($jobs as $job) {
            $job->embedding = $gemini->embed($job->searchableText());
            $job->save();
            $bar->advance();
        }
    });

    $bar->finish();
    $this->newLine();
    $this->info('Embeddings rebuilt.');
})->purpose('Recreate the search embedding of every job');

// A worker that crashed mid-task leaves rows "running" forever: mark them failed.
Artisan::command('jobpilot:prune-tasks', function () {
    $stuck = AiTask::whereIn('status', ['queued', 'running'])
        ->where('updated_at', '<', now()->subMinutes(15))
        ->update(['status' => 'failed', 'error' => 'The task stopped unexpectedly. Please try again.', 'finished_at' => now()]);

    $old = AiTask::where('created_at', '<', now()->subDays(7))->delete();

    $this->info("Marked {$stuck} stuck task(s) as failed, deleted {$old} old task(s).");
})->purpose('Clean up stuck and old AI tasks');

Schedule::command('jobpilot:prune-tasks')->hourly();
