<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RunAiTask;
use App\Models\Resume;
use App\Services\ExperienceCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResumeController extends Controller
{
    /** The resume currently used for matching and cover letters. */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->activeResume()]);
    }

    /**
     * Upload a PDF resume. The file is saved now; Gemini reads it in the background.
     * Returns 202 with an AI task to poll.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ]);

        $file = $request->file('file');
        $path = $file->store('resumes/'.$request->user()->id);

        return $this->queueAiTask($request->user(), 'parse_resume', [
            'path' => $path,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    /** Let the user correct anything the AI got wrong. */
    public function update(Request $request, Resume $resume, ExperienceCalculator $calculator): JsonResponse
    {
        $this->ensureOwns($resume, $request->user());

        $data = $request->validate([
            'parsed' => ['required', 'array'],
            'parsed.name' => ['required', 'string', 'max:150'],
            'parsed.email' => ['nullable', 'string', 'max:255'],
            'parsed.phone' => ['nullable', 'string', 'max:50'],
            'parsed.headline' => ['nullable', 'string', 'max:200'],
            'parsed.summary' => ['nullable', 'string', 'max:3000'],
            // null = "work it out from my work history"
            'parsed.total_experience_years' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'parsed.skills' => ['present', 'array', 'max:100'],
            'parsed.skills.*' => ['nullable', 'string', 'max:60'],
            'parsed.experience' => ['nullable', 'array', 'max:30'],
            'parsed.experience.*.role' => ['nullable', 'string', 'max:150'],
            'parsed.experience.*.company' => ['nullable', 'string', 'max:150'],
            'parsed.experience.*.period' => ['nullable', 'string', 'max:100'],
            'parsed.experience.*.highlights' => ['nullable', 'array', 'max:20'],
            'parsed.experience.*.highlights.*' => ['string', 'max:500'],
            'parsed.projects' => ['nullable', 'array', 'max:30'],
            'parsed.projects.*.name' => ['nullable', 'string', 'max:150'],
            'parsed.projects.*.description' => ['nullable', 'string', 'max:1000'],
            'parsed.projects.*.tech' => ['nullable', 'array', 'max:30'],
            'parsed.projects.*.tech.*' => ['string', 'max:60'],
            'parsed.education' => ['nullable', 'string', 'max:1000'],
        ]);

        $parsed = $data['parsed'];
        $parsed['skills'] = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $parsed['skills']))));

        if (! isset($parsed['total_experience_years'])) {
            $parsed = RunAiTask::withCalculatedExperience($parsed, $calculator);
        } else {
            $parsed['total_experience_years'] = round((float) $parsed['total_experience_years'], 1);
            $parsed['experience_source'] = 'manual';
        }

        $resume->update(['parsed' => $parsed]);

        return response()->json(['data' => $resume->fresh()]);
    }
}
