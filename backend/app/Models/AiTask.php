<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A background AI request. The controller creates it (status "queued"), the
 * RunAiTask job moves it through "running" -> "done" / "failed" and the
 * frontend polls GET /api/tasks/{id} to show a progress bar.
 */
class AiTask extends Model
{
    use HasUuids;

    public const TYPES = ['parse_resume', 'parse_job', 'analyze', 'cover_letter', 'interview_questions'];

    /**
     * A task still queued after this long, while the worker shows no sign of life,
     * means no queue worker is running. (One worker runs tasks one after another,
     * so waiting behind a slow task is normal and does not count.)
     */
    public const QUEUED_STALE_AFTER = 120;

    /** Longer than the RunAiTask timeout (200s): the worker must have died. */
    public const RUNNING_STALE_AFTER = 240;

    protected $fillable = [
        'user_id', 'type', 'status', 'progress', 'message', 'subject_type', 'subject_id',
        'input', 'result', 'error', 'started_at', 'finished_at',
    ];

    // The input can hold a whole job post or a file path: not needed by the client.
    protected $hidden = ['input', 'user_id'];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'result' => 'array',
            'progress' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'failed'], true);
    }

    /**
     * Marks a task that will never finish as failed, so the progress bar stops
     * and the user can try again. Returns true when the task was stale.
     */
    public function failIfStale(): bool
    {
        if ($this->isFinished()) {
            return false;
        }

        $idle = $this->updated_at?->diffInSeconds(now()) ?? 0;

        $error = match (true) {
            $this->status === 'queued' && $idle > self::QUEUED_STALE_AFTER && ! self::workerSeemsAlive()
                => 'The AI task never started. Make sure the queue worker is running (php artisan queue:work), then try again.',
            $this->status === 'running' && $idle > self::RUNNING_STALE_AFTER
                => 'The AI task stopped unexpectedly (the queue worker may have been closed). Please try again.',
            default => null,
        };

        if (! $error) {
            return false;
        }

        $this->update(['status' => 'failed', 'message' => 'Failed', 'error' => $error, 'finished_at' => now()]);

        return true;
    }

    /** Some task is being worked on, or one finished recently. */
    public static function workerSeemsAlive(): bool
    {
        return static::where('status', 'running')
            ->where('updated_at', '>', now()->subSeconds(self::RUNNING_STALE_AFTER))
            ->exists()
            || static::where('finished_at', '>', now()->subSeconds(self::QUEUED_STALE_AFTER))->exists();
    }

    public function step(int $progress, string $message): void
    {
        $this->update(['status' => 'running', 'progress' => $progress, 'message' => $message]);
    }
}
