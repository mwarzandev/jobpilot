<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per background AI request (resume parse, job extraction, cover letter...).
     * The queue worker updates status/progress and the frontend polls it.
     */
    public function up(): void
    {
        Schema::create('ai_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');                       // parse_resume | parse_job | analyze | cover_letter | interview_questions
            $table->string('status')->default('queued');  // queued | running | done | failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('message')->nullable();        // human-readable step, e.g. "Reading your resume"
            $table->string('subject_type')->nullable();   // what the task works on (job post, resume)
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('input')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tasks');
    }
};
