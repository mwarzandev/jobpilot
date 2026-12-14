<?php

namespace App\Services;

use App\Models\JobPost;

/**
 * All the "AI" features of the app live here. Each method builds a prompt,
 * asks Gemini for a structured answer and returns plain PHP arrays/strings.
 *
 *  Automation          -> parseResume(), parseJobPost()
 *  Content generation  -> analyzeMatch(), coverLetter(), interviewQuestions()
 *  Smart search        -> handled by GeminiService::embed() in JobPostController
 */
class JobAssistant
{
    public function __construct(private GeminiService $gemini) {}

    // ------------------------------------------------------------------ Automation

    public function parseResume(string $bytes, string $mime): array
    {
        $prompt = <<<'TXT'
        You are a resume parser. Read the attached resume and extract the candidate's details.
        Only use information that is actually in the resume. Use null or empty lists when something is missing.
        For every job in experience, copy the dates into period exactly as written, and also give
        start and end as "YYYY-MM" (use "YYYY-01" when only the year is known, and "present" for a current job).
        total_experience_years is your estimate; the app recalculates it from the dates.
        TXT;

        return $this->gemini->generateJson($prompt, [
            'type' => 'OBJECT',
            'properties' => [
                'name' => ['type' => 'STRING'],
                'email' => ['type' => 'STRING', 'nullable' => true],
                'phone' => ['type' => 'STRING', 'nullable' => true],
                'headline' => ['type' => 'STRING', 'description' => 'One-line professional title'],
                'summary' => ['type' => 'STRING'],
                'total_experience_years' => ['type' => 'NUMBER'],
                'skills' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'experience' => ['type' => 'ARRAY', 'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'role' => ['type' => 'STRING'],
                        'company' => ['type' => 'STRING'],
                        'period' => ['type' => 'STRING'],
                        'start' => ['type' => 'STRING', 'nullable' => true, 'description' => 'YYYY-MM'],
                        'end' => ['type' => 'STRING', 'nullable' => true, 'description' => 'YYYY-MM or present'],
                        'highlights' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    ],
                ]],
                'projects' => ['type' => 'ARRAY', 'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'name' => ['type' => 'STRING'],
                        'tech' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                        'description' => ['type' => 'STRING'],
                    ],
                ]],
                'education' => ['type' => 'STRING'],
            ],
            'required' => ['name', 'skills', 'summary'],
        ], ['mime' => $mime, 'data' => $bytes]);
    }

    public function parseJobPost(string $text): array
    {
        $prompt = <<<TXT
        Extract structured information from this job posting. Do not invent details:
        use null when the posting does not say. work_mode must be one of remote, hybrid, onsite or null.
        skills: the technical skills and tools the job asks for, short names only (e.g. "Laravel", "React").
        summary: 2-3 sentences describing the role in plain English.

        JOB POSTING:
        """
        {$text}
        """
        TXT;

        return $this->gemini->generateJson($prompt, [
            'type' => 'OBJECT',
            'properties' => [
                'title' => ['type' => 'STRING'],
                'company' => ['type' => 'STRING', 'nullable' => true],
                'location' => ['type' => 'STRING', 'nullable' => true],
                'work_mode' => ['type' => 'STRING', 'nullable' => true, 'enum' => ['remote', 'hybrid', 'onsite']],
                'employment_type' => ['type' => 'STRING', 'nullable' => true],
                'salary' => ['type' => 'STRING', 'nullable' => true],
                'experience_required' => ['type' => 'STRING', 'nullable' => true],
                'skills' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'summary' => ['type' => 'STRING'],
                'contact_email' => ['type' => 'STRING', 'nullable' => true],
            ],
            'required' => ['title', 'skills', 'summary'],
        ]);
    }

    // ---------------------------------------------------------- Content generation

    public function analyzeMatch(array $resume, JobPost $job): array
    {
        $prompt = <<<TXT
        You are an honest technical recruiter. Compare the candidate with the job and score the fit from 0 to 100.
        Be realistic: do not inflate the score. Base everything only on the resume and job below.
        missing_skills: skills the job asks for that the resume does not show.
        suggestions: concrete, short actions the candidate can take before applying or interviewing.

        {$this->context($resume, $job)}
        TXT;

        return $this->gemini->generateJson($prompt, [
            'type' => 'OBJECT',
            'properties' => [
                'score' => ['type' => 'INTEGER'],
                'verdict' => ['type' => 'STRING', 'description' => 'One sentence overall verdict'],
                'matching_skills' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'missing_skills' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'strengths' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'suggestions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['score', 'verdict', 'matching_skills', 'missing_skills', 'strengths', 'suggestions'],
        ]);
    }

    /**
     * @param  string  $tone    professional | friendly | confident
     * @param  string  $length  short | medium
     */
    public function coverLetter(array $resume, JobPost $job, string $tone = 'professional', string $length = 'medium'): string
    {
        $words = $length === 'short' ? '120-160' : '220-280';

        $prompt = <<<TXT
        Write a cover letter for this candidate and job.
        - Tone: {$tone}. Length: {$words} words. Plain text only, no markdown, no placeholders like [Company].
        - Start with "Dear Hiring Team," and end with "Best regards," followed by the candidate's name.
        - Mention 2-3 specific, relevant things from the resume that match the job.
        - Only claim skills and experience that appear in the resume. Never invent anything.
        - Sound like a real person, not a template. Avoid clichés like "I am writing to express my interest".

        {$this->context($resume, $job)}
        TXT;

        return $this->gemini->generateText($prompt);
    }

    public function interviewQuestions(array $resume, JobPost $job): array
    {
        $prompt = <<<TXT
        Prepare this candidate for an interview for the job below. Write 8 likely interview questions:
        a mix of technical questions about the job's skills, questions about the candidate's own projects and
        experience, and 1-2 behavioural questions. For each, give short tips on how THIS candidate should answer,
        using their real experience from the resume.

        {$this->context($resume, $job)}
        TXT;

        $result = $this->gemini->generateJson($prompt, [
            'type' => 'OBJECT',
            'properties' => [
                'questions' => ['type' => 'ARRAY', 'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'question' => ['type' => 'STRING'],
                        'category' => ['type' => 'STRING', 'enum' => ['technical', 'experience', 'behavioural']],
                        'answer_tips' => ['type' => 'STRING'],
                    ],
                    'required' => ['question', 'category', 'answer_tips'],
                ]],
            ],
            'required' => ['questions'],
        ]);

        return $result['questions'] ?? [];
    }

    private function context(array $resume, JobPost $job): string
    {
        $resumeJson = json_encode($resume, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $skills = implode(', ', $job->skills ?? []);

        return <<<TXT
        CANDIDATE RESUME (JSON):
        {$resumeJson}

        JOB:
        Title: {$job->title}
        Company: {$job->company}
        Location: {$job->location} ({$job->work_mode})
        Experience required: {$job->experience_required}
        Skills: {$skills}
        Full posting:
        """
        {$job->raw_text}
        """
        TXT;
    }
}
