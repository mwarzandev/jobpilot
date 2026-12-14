<?php

namespace App\Models;

use App\Services\VectorSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobPost extends Model
{
    protected $fillable = [
        'user_id', 'title', 'company', 'location', 'work_mode', 'employment_type', 'salary',
        'experience_required', 'skills', 'summary', 'contact_email', 'source_url',
        'raw_text', 'embedding',
    ];

    // The vectors are large and only useful on the server.
    protected $hidden = ['embedding', 'embedding_vector'];

    protected function casts(): array
    {
        return ['skills' => 'array', 'embedding' => 'array'];
    }

    protected static function booted(): void
    {
        // Keep the pgvector column in sync with the JSON embedding (no-op on SQLite/MySQL).
        static::saved(function (JobPost $job) {
            if ($job->wasChanged('embedding') || $job->wasRecentlyCreated) {
                app(VectorSearch::class)->store($job);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function application(): HasOne
    {
        return $this->hasOne(Application::class);
    }

    /** Text that represents this job for semantic search. */
    public function searchableText(): string
    {
        return implode("\n", array_filter([
            $this->title,
            $this->company,
            $this->location,
            $this->work_mode,
            $this->employment_type,
            'Skills: '.implode(', ', $this->skills ?? []),
            $this->summary,
        ]));
    }
}
