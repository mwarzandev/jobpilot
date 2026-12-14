<?php

namespace Tests\Feature;

use App\Models\JobPost;
use App\Models\Resume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class PaginationAndResumeEditTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    public function test_jobs_are_paginated(): void
    {
        $user = $this->signIn();

        foreach (range(1, 25) as $i) {
            JobPost::create(['user_id' => $user->id, 'title' => "Job {$i}", 'raw_text' => 'x'])
                ->application()->create(['status' => 'saved']);
        }

        $this->getJson('/api/jobs?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.title', 'Job 25')
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/jobs?per_page=10&page=3')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson('/api/jobs?per_page=500')->assertUnprocessable();
    }

    public function test_user_can_fix_the_parsed_resume(): void
    {
        $user = $this->signIn();
        $resume = Resume::create([
            'user_id' => $user->id, 'file_name' => 'cv.pdf', 'file_path' => 'cv.pdf', 'is_active' => true,
            'parsed' => ['name' => 'Warzan', 'skills' => ['PHP'], 'summary' => 's', 'total_experience_years' => 1.5],
        ]);

        // Manual number wins.
        $this->putJson("/api/resume/{$resume->id}", ['parsed' => [
            'name' => 'Muhammad Warzan', 'skills' => ['PHP', ' Laravel ', 'PHP', ''], 'summary' => 's',
            'total_experience_years' => 2.75,
        ]])->assertOk()
            ->assertJsonPath('data.parsed.name', 'Muhammad Warzan')
            ->assertJsonPath('data.parsed.skills', ['PHP', 'Laravel'])
            ->assertJsonPath('data.parsed.total_experience_years', 2.8)
            ->assertJsonPath('data.parsed.experience_source', 'manual');

        // null = calculate from the work history.
        $this->putJson("/api/resume/{$resume->id}", ['parsed' => [
            'name' => 'Muhammad Warzan', 'skills' => ['PHP'], 'summary' => 's', 'total_experience_years' => null,
            'experience' => [['role' => 'Dev', 'company' => 'X', 'period' => '2021 - 2022', 'highlights' => ['Built APIs']]],
        ]])->assertOk()
            ->assertJsonPath('data.parsed.total_experience_years', 2)
            ->assertJsonPath('data.parsed.experience_source', 'calculated');

        $this->putJson("/api/resume/{$resume->id}", ['parsed' => ['name' => '', 'skills' => 'not-a-list']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parsed.name', 'parsed.skills']);
    }
}
