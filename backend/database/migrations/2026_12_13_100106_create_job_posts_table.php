<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Named job_posts because Laravel already uses "jobs" for its queue.
        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('company')->nullable();
            $table->string('location')->nullable();
            $table->string('work_mode')->nullable();      // remote | hybrid | onsite
            $table->string('employment_type')->nullable(); // full-time, contract...
            $table->string('salary')->nullable();
            $table->string('experience_required')->nullable();
            $table->json('skills')->nullable();
            $table->text('summary')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('source_url')->nullable();
            $table->longText('raw_text');
            $table->json('embedding')->nullable();         // vector for smart search
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_posts');
    }
};
