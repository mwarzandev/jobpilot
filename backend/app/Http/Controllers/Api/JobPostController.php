<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\JobPost;
use App\Services\GeminiService;
use App\Services\VectorSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class JobPostController extends Controller
{
    /** Paginated list: ?page=2&per_page=20&status=applied */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(Application::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $jobs = $request->user()->jobPosts()
            ->with('application')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->whereHas('application', fn ($a) => $a->where('status', $status)))
            ->latest()
            ->latest('id')
            ->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => $jobs->items(),
            'meta' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'per_page' => $jobs->perPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    public function show(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->ensureOwns($jobPost, $request->user());

        return response()->json(['data' => $jobPost->load('application')]);
    }

    /**
     * Automation: paste a job post (or its URL). The text is checked now; Gemini
     * extracts the fields and builds the search embedding in the background.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required_without:url', 'nullable', 'string', 'min:50', 'max:30000'],
            'url' => ['required_without:text', 'nullable', 'url', 'max:2048'],
        ]);

        // Fetching the page is quick and its errors are best shown as form errors.
        $text = $data['text'] ?? $this->fetchPageText($data['url']);

        return $this->queueAiTask($request->user(), 'parse_job', [
            'text' => $text,
            'url' => $data['url'] ?? null,
        ]);
    }

    public function destroy(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->ensureOwns($jobPost, $request->user());

        $jobPost->delete();

        return response()->json(null, 204);
    }

    /**
     * Smart search: finds jobs by meaning, not exact words.
     * "remote Laravel jobs" also finds "PHP backend developer, work from home".
     */
    public function search(Request $request, GeminiService $gemini, VectorSearch $vectors): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $queryVector = $gemini->embed($data['q'], 'RETRIEVAL_QUERY');

        $results = $vectors->search($request->user()->id, $queryVector, $data['limit'] ?? 10);

        return response()->json(['data' => $results]);
    }

    /** Tracker summary for the dashboard. */
    public function stats(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $applications = Application::whereHas('jobPost', fn ($q) => $q->where('user_id', $userId));

        $counts = (clone $applications)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json(['data' => [
            'total' => JobPost::where('user_id', $userId)->count(),
            'by_status' => collect(Application::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
            'average_match' => (int) round((clone $applications)->whereNotNull('match_score')->avg('match_score') ?? 0),
        ]]);
    }

    private function fetchPageText(string $url): string
    {
        try {
            $html = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (JobPilot)'])
                ->get($url)
                ->throw()
                ->body();
        } catch (Throwable) {
            throw ValidationException::withMessages(['url' => 'Could not open this link. Paste the job text instead.']);
        }

        $html = preg_replace('#<(script|style|noscript|svg)[^>]*>.*?</\1>#si', ' ', $html);
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));

        if (mb_strlen($text) < 200) {
            throw ValidationException::withMessages(['url' => 'This page has no readable job text (it may need JavaScript). Paste the job text instead.']);
        }

        return mb_substr($text, 0, 30000);
    }
}
