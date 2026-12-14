<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * PostgreSQL only: a real `vector` column with an HNSW index, so semantic search
     * is done by the database (ORDER BY embedding_vector <=> :query LIMIT n) instead
     * of loading every job into PHP. On SQLite/MySQL this migration does nothing and
     * the app keeps using the JSON column + PHP cosine fallback.
     *
     * The dimension must match GEMINI_EMBEDDING_DIMENSIONS (default 768). pgvector's
     * HNSW index supports up to 2000 dimensions, which is why we do not use 3072.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $dims = (int) config('services.gemini.embedding_dimensions', 768);

        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        DB::statement("ALTER TABLE job_posts ADD COLUMN IF NOT EXISTS embedding_vector vector({$dims})");
        DB::statement('CREATE INDEX IF NOT EXISTS job_posts_embedding_vector_hnsw ON job_posts USING hnsw (embedding_vector vector_cosine_ops)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS job_posts_embedding_vector_hnsw');
        DB::statement('ALTER TABLE job_posts DROP COLUMN IF EXISTS embedding_vector');
    }
};
