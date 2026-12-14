<?php

namespace Tests\Feature;

use App\Models\JobPost;
use App\Models\User;
use App\Services\VectorSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Only runs against PostgreSQL with pgvector. Locally:
 *   DB_CONNECTION=pgsql DB_DATABASE=jobpilot_test GEMINI_EMBEDDING_DIMENSIONS=3 php artisan test --filter=Pgvector
 */
class PgvectorSearchTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    public function test_database_ranks_jobs_with_the_vector_index(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL + pgvector.');
        }

        $this->fakeGemini();
        $user = $this->signIn();
        $other = User::factory()->create();

        $this->assertTrue(app(VectorSearch::class)->usesPgvector());

        JobPost::create(['user_id' => $user->id, 'title' => 'Frontend', 'raw_text' => 'x', 'embedding' => [0, 1, 0]]);
        JobPost::create(['user_id' => $user->id, 'title' => 'Backend', 'raw_text' => 'x', 'embedding' => [1, 0, 0.5]]);
        JobPost::create(['user_id' => $other->id, 'title' => 'Not yours', 'raw_text' => 'x', 'embedding' => [1, 0, 0.5]]);

        $this->assertSame(3, DB::table('job_posts')->whereNotNull('embedding_vector')->count());

        $this->getJson('/api/jobs/search?q=remote laravel')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Backend')
            ->assertJsonPath('data.0.similarity', 1)
            ->assertJsonMissingPath('data.0.embedding_vector');
    }
}
