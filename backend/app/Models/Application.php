<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends Model
{
    public const STATUSES = ['saved', 'applied', 'interview', 'offer', 'rejected'];

    protected $fillable = [
        'job_post_id', 'resume_id', 'status', 'match_score', 'match_report',
        'cover_letter', 'interview_questions', 'notes', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'match_report' => 'array',
            'interview_questions' => 'array',
            'applied_at' => 'datetime',
        ];
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
}
