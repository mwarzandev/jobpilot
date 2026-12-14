<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin wrapper around the Gemini REST API.
 *
 * - generateJson(): asks Gemini for structured JSON that follows a schema
 * - generateText(): plain text generation (cover letters etc.)
 * - embed():        turns text into a vector for semantic ("smart") search
 */
class GeminiService
{
    private string $baseUrl;

    public function __construct(
        private ?string $apiKey = null,
        private ?string $model = null,
        private ?string $embeddingModel = null,
        private ?array $fallbackModels = null,
    ) {
        $this->apiKey ??= config('services.gemini.key');
        $this->model ??= config('services.gemini.model');
        $this->embeddingModel ??= config('services.gemini.embedding_model');
        $this->fallbackModels ??= array_filter(array_map('trim', explode(',', (string) config('services.gemini.fallback_models'))));
        $this->baseUrl = rtrim(config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
    }

    /**
     * Generate structured JSON that matches $schema.
     *
     * @param  array|null  $file  ['mime' => 'application/pdf', 'data' => <raw bytes>]
     */
    public function generateJson(string $prompt, array $schema, ?array $file = null): array
    {
        $response = $this->generate($prompt, $file, [
            'responseMimeType' => 'application/json',
            'responseSchema' => $schema,
            'temperature' => 0.2,
        ]);

        $decoded = json_decode($response, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Gemini did not return valid JSON.');
        }

        return $decoded;
    }

    public function generateText(string $prompt, float $temperature = 0.7): string
    {
        return trim($this->generate($prompt, null, ['temperature' => $temperature]));
    }

    /**
     * @param  string  $taskType  RETRIEVAL_DOCUMENT when storing, RETRIEVAL_QUERY when searching
     * @return float[]
     */
    public function embed(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): array
    {
        $payload = [
            'model' => "models/{$this->embeddingModel}",
            'content' => ['parts' => [['text' => mb_substr($text, 0, 8000)]]],
            'taskType' => $taskType,
        ];

        // 768 dimensions: enough quality for search, and small enough for a pgvector HNSW index.
        if ($dims = (int) config('services.gemini.embedding_dimensions')) {
            $payload['outputDimensionality'] = $dims;
        }

        $json = $this->send(["models/{$this->embeddingModel}:embedContent"], $payload);

        $values = $json['embedding']['values'] ?? null;

        if (! is_array($values)) {
            throw new RuntimeException('Gemini returned no embedding.');
        }

        return $values;
    }

    /** Cosine similarity between two vectors (1 = same meaning, 0 = unrelated). */
    public static function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        $n = count($a);

        // Vectors from different embedding sizes cannot be compared (run jobpilot:reembed).
        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }

        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] ** 2;
            $nb += $b[$i] ** 2;
        }

        return ($na && $nb) ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }

    private function generate(string $prompt, ?array $file, array $generationConfig): string
    {
        $parts = [];

        if ($file) {
            $parts[] = ['inline_data' => [
                'mime_type' => $file['mime'],
                'data' => base64_encode($file['data']),
            ]];
        }

        $parts[] = ['text' => $prompt];

        $payload = [
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => $generationConfig,
        ];

        // Free-tier models are sometimes overloaded (503/429). Try the main model
        // first, then each fallback model, all within one time budget.
        $models = array_values(array_unique([$this->model, ...$this->fallbackModels]));
        $json = $this->send(array_map(fn ($m) => "models/{$m}:generateContent", $models), $payload);

        $text = collect($json['candidates'][0]['content']['parts'] ?? [])
            ->pluck('text')
            ->filter()
            ->implode('');

        if ($text === '') {
            $reason = $json['candidates'][0]['finishReason'] ?? $json['promptFeedback']['blockReason'] ?? 'unknown';
            throw new RuntimeException("Gemini returned an empty response (reason: {$reason}).");
        }

        return $text;
    }

    /**
     * Tries each endpoint (main model, then fallbacks) up to twice while Google
     * says it is busy, but never for longer than the time budget. This keeps one
     * AI task well below the queue job timeout, so a slow Gemini ends in a clear
     * error instead of a worker being killed halfway.
     *
     * @param  string[]  $paths
     */
    private function send(array $paths, array $payload): array
    {
        if (! $this->apiKey) {
            throw new RuntimeException('GEMINI_API_KEY is not set in .env');
        }

        $budget = (float) config('services.gemini.time_budget', 150);
        $perRequest = (float) config('services.gemini.request_timeout', 45);
        $deadline = microtime(true) + $budget;
        $last = null;

        foreach ($paths as $path) {
            foreach ([0, 2] as $waitSeconds) {
                $remaining = $deadline - microtime(true);

                if ($remaining < $waitSeconds + 5) {
                    break 2;
                }

                if ($waitSeconds) {
                    usleep($waitSeconds * 1_000_000);
                    $remaining -= $waitSeconds;
                }

                try {
                    return $this->post($path, $payload, (int) max(5, min($perRequest, $remaining)));
                } catch (GeminiBusyException $e) {
                    $last = $e;
                    // e.g. "models/gemini-flash-latest:generateContent busy: high demand" in storage/logs/laravel.log
                    Log::info("Gemini attempt failed: {$path} busy: {$e->getMessage()}");
                }
            }
        }

        throw new GeminiBusyException('Gemini is busy right now (all models tried). Please try again in a minute.', previous: $last);
    }

    private function post(string $path, array $payload, int $timeout): array
    {
        try {
            return Http::withHeaders(['x-goog-api-key' => $this->apiKey])
                ->timeout($timeout)
                ->post("{$this->baseUrl}/{$path}", $payload)
                ->throw()
                ->json();
        } catch (RequestException $e) {
            if ($this->isBusy($e)) {
                throw new GeminiBusyException($e->response?->json('error.message') ?? 'busy', previous: $e);
            }
            $message = $e->response?->json('error.message') ?? $e->getMessage();
            throw new RuntimeException("Gemini API error: {$message}", previous: $e);
        } catch (ConnectionException $e) {
            if (str_contains($e->getMessage(), 'cURL error 28')) {
                throw new GeminiBusyException('timed out', previous: $e);
            }
            throw new RuntimeException('Could not connect to Gemini: '.$e->getMessage(), previous: $e);
        }
    }

    private function isBusy(\Throwable $e): bool
    {
        return $e instanceof RequestException && in_array($e->response?->status(), [429, 500, 503, 504]);
    }
}
