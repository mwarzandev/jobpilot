<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    /** Match score, matching/missing skills and tips (runs in the queue). */
    public function analyze(Request $request, JobPost $jobPost): JsonResponse
    {
        return $this->queueForJob($request, $jobPost, 'analyze');
    }

    public function coverLetter(Request $request, JobPost $jobPost): JsonResponse
    {
        $data = $request->validate([
            'tone' => ['nullable', Rule::in(['professional', 'friendly', 'confident'])],
            'length' => ['nullable', Rule::in(['short', 'medium'])],
        ]);

        return $this->queueForJob($request, $jobPost, 'cover_letter', [
            'tone' => $data['tone'] ?? 'professional',
            'length' => $data['length'] ?? 'medium',
        ]);
    }

    public function interviewQuestions(Request $request, JobPost $jobPost): JsonResponse
    {
        return $this->queueForJob($request, $jobPost, 'interview_questions');
    }

    /** Tracker: change status, edit the cover letter, add notes. */
    public function update(Request $request, Application $application): JsonResponse
    {
        $this->ensureOwns($application->jobPost, $request->user());

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(Application::STATUSES)],
            'cover_letter' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        if (($data['status'] ?? null) === 'applied' && ! $application->applied_at) {
            $data['applied_at'] = now();
        }

        $application->update($data);

        return response()->json(['data' => $application->fresh()]);
    }

    private function queueForJob(Request $request, JobPost $jobPost, string $type, array $input = []): JsonResponse
    {
        $user = $request->user();
        $this->ensureOwns($jobPost, $user);

        // Checked now (not in the worker) so the user gets a normal form error at once.
        $resume = $this->activeResume($user);

        return $this->queueAiTask($user, $type, [...$input, 'resume_id' => $resume->id], 'job_post', $jobPost->id);
    }

    private function activeResume(User $user): Resume
    {
        $resume = $user->activeResume();

        if (! $resume?->parsed) {
            throw ValidationException::withMessages(['resume' => 'Upload your resume first.']);
        }

        return $resume;
    }
}
