<?php

namespace App\Services;

use App\Models\JobPost;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Semantic search over a user's jobs.
 *
 *  - PostgreSQL + pgvector: the database does the ranking with the HNSW index
 *    (ORDER BY embedding_vector <=> :query LIMIT n). Scales to many thousands of rows.
 *  - Anything else (SQLite/MySQL): streams the user's jobs in chunks and keeps only
 *    the best N in memory, so it no longer loads every row at once.
 */
class VectorSearch
{
    private ?bool $pgvector = null;

    public function usesPgvector(): bool
    {
        return $this->pgvector ??= DB::getDriverName() === 'pgsql'
            && Schema::hasColumn('job_posts', 'embedding_vector');
    }

    /** Copy the JSON embedding into the pgvector column. */
    public function store(JobPost $job): void
    {
        if (! $this->usesPgvector() || ! is_array($job->embedding)) {
            return;
        }

        DB::table('job_posts')->where('id', $job->id)->update([
            'embedding_vector' => DB::raw("'".self::literal($job->embedding)."'::vector"),
        ]);
    }

    /**
     * @param  float[]  $query
     * @return Collection<int, JobPost> jobs with a `similarity` attribute, best first
     */
    public function search(int $userId, array $query, int $limit = 10): Collection
    {
        return $this->usesPgvector()
            ? $this->searchPgvector($userId, $query, $limit)
            : $this->searchInPhp($userId, $query, $limit);
    }

    private function searchPgvector(int $userId, array $query, int $limit): Collection
    {
        $vector = self::literal($query);

        return JobPost::with('application')
            ->where('user_id', $userId)
            ->whereNotNull('embedding_vector')
            ->select('job_posts.*')
            ->selectRaw('1 - (embedding_vector <=> ?::vector) as similarity', [$vector])
            ->orderByRaw('embedding_vector <=> ?::vector', [$vector])
            ->limit($limit)
            ->get()
            ->each(fn (JobPost $job) => $job->setAttribute('similarity', round((float) $job->similarity, 4)));
    }

    private function searchInPhp(int $userId, array $query, int $limit): Collection
    {
        $best = []; // id => similarity, never more than $limit entries

        JobPost::where('user_id', $userId)
            ->whereNotNull('embedding')
            ->select(['id', 'embedding'])
            ->chunkById(200, function ($jobs) use (&$best, $query, $limit) {
                foreach ($jobs as $job) {
                    $best[$job->id] = GeminiService::cosine($query, $job->embedding ?? []);
                }
                arsort($best);
                $best = array_slice($best, 0, $limit, true);
            });

        if (! $best) {
            return collect();
        }

        $jobs = JobPost::with('application')->whereIn('id', array_keys($best))->get()->keyBy('id');

        return collect($best)
            ->map(fn ($score, $id) => $jobs[$id]?->setAttribute('similarity', round($score, 4)))
            ->filter()
            ->values();
    }

    /** PHP array -> pgvector text literal: [0.1,0.2,...] */
    public static function literal(array $vector): string
    {
        return '['.implode(',', array_map(fn ($v) => (float) $v, $vector)).']';
    }
}
