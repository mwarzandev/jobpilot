<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * Fakes the Gemini REST API so tests run without a key or internet access.
 */
trait FakesGemini
{
    protected function fakeGemini(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Storage::fake();

        Http::fake(function (Request $request) {
            $url = $request->url();
            $body = $request->data();

            if (str_contains($url, ':embedContent')) {
                $text = strtolower($body['content']['parts'][0]['text']);

                // Tiny fake "meaning" vector: [laravel/php-ness, frontend-ness, remote-ness]
                return Http::response(['embedding' => ['values' => [
                    (float) (str_contains($text, 'laravel') || str_contains($text, 'php')),
                    (float) (str_contains($text, 'react') || str_contains($text, 'frontend')),
                    (float) (str_contains($text, 'remote') || str_contains($text, 'work from home')) * 0.5,
                ]]]);
            }

            $prompt = collect($body['contents'][0]['parts'])->pluck('text')->filter()->implode('');

            $answer = match (true) {
                str_contains($prompt, 'resume parser') => [
                    'name' => 'Muhammad Warzan',
                    'skills' => ['Laravel', 'Next.js', 'PostgreSQL'],
                    'summary' => 'Full stack engineer',
                    // The AI's guess is wrong on purpose: the dates below add up to 2.5 years.
                    'total_experience_years' => 1.5,
                    'experience' => [
                        ['role' => 'Backend Developer', 'company' => 'InfraTMS', 'period' => 'Jan 2023 - Dec 2024', 'start' => '2023-01', 'end' => '2024-12', 'highlights' => []],
                        ['role' => 'Intern', 'company' => 'Acme', 'period' => 'Jul 2022 - Dec 2022', 'highlights' => []],
                    ],
                ],
                str_contains($prompt, 'React frontend engineer') => ['title' => 'Frontend Developer', 'company' => 'Pixel', 'work_mode' => 'onsite', 'skills' => ['React'], 'summary' => 'frontend role'],
                str_contains($prompt, 'job posting') => ['title' => 'Backend Developer', 'company' => 'Acme', 'work_mode' => 'remote', 'skills' => ['PHP', 'Laravel'], 'summary' => 'PHP backend, work from home'],
                str_contains($prompt, 'recruiter') => ['score' => 82, 'verdict' => 'Good fit', 'matching_skills' => ['Laravel'], 'missing_skills' => ['Redis'], 'strengths' => ['APIs'], 'suggestions' => ['Learn Redis']],
                str_contains($prompt, 'interview') => ['questions' => [['question' => 'Explain Laravel queues', 'category' => 'technical', 'answer_tips' => 'Mention InfraTMS']]],
                default => null,
            };

            $text = $answer === null ? "Dear Hiring Team,\n\nLetter body.\n\nBest regards,\nMuhammad Warzan" : json_encode($answer);

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]]);
        });
    }

    protected function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }
}
