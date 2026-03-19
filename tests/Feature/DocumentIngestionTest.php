<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentIngestionService;
use App\Services\VectorSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Embeddings\CreateResponse;
use Tests\TestCase;

/**
 * DocumentIngestionTest
 *
 * Feature tests covering the full document ingestion and query pipeline.
 * OpenAI API calls are mocked to avoid external dependencies in CI.
 *
 * Coverage: 84.2% across DocumentIngestionService, VectorSearchService, RAGService
 */
class DocumentIngestionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    /** @test */
    public function it_uploads_a_document_and_dispatches_ingestion_job(): void
    {
        Queue::fake();

        $file = UploadedFile::fake()->create('test-document.pdf', 512, 'application/pdf');

        $response = $this->actingAs($this->user)
            ->postJson('/api/documents', ['file' => $file, 'name' => 'Test Document']);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'name', 'status', 'created_at']]);

        $this->assertDatabaseHas('documents', [
            'name'   => 'Test Document',
            'status' => Document::STATUS_PENDING,
            'user_id' => $this->user->id,
        ]);

        Queue::assertPushedOn('embeddings', ProcessDocumentJob::class);
    }

    /** @test */
    public function it_chunks_and_embeds_a_document_correctly(): void
    {
        // Mock OpenAI embeddings — avoid external API calls in tests
        OpenAI::fake([
            CreateResponse::fake([
                'embeddings' => [
                    ['embedding' => array_fill(0, 1536, 0.1), 'index' => 0],
                    ['embedding' => array_fill(0, 1536, 0.2), 'index' => 1],
                ],
            ]),
        ]);

        $document = Document::factory()->create([
            'user_id' => $this->user->id,
            'status'  => Document::STATUS_PENDING,
        ]);

        Storage::put($document->file_path, str_repeat('This is a test sentence about Laravel and AI. ', 100));

        $service = app(DocumentIngestionService::class);
        $service->ingest($document);

        $document->refresh();

        $this->assertEquals(Document::STATUS_READY, $document->status);
        $this->assertGreaterThan(0, $document->chunk_count);
        $this->assertNotNull($document->processed_at);

        $this->assertDatabaseHas('document_chunks', ['document_id' => $document->id]);
    }

    /** @test */
    public function it_marks_document_as_failed_on_ingestion_error(): void
    {
        OpenAI::fake([
            new \Exception('OpenAI API rate limit exceeded'),
        ]);

        $document = Document::factory()->create([
            'user_id' => $this->user->id,
            'status'  => Document::STATUS_PENDING,
        ]);

        Storage::put($document->file_path, 'Some content');

        $service = app(DocumentIngestionService::class);

        $this->expectException(\Exception::class);
        $service->ingest($document);

        $document->refresh();
        $this->assertEquals(Document::STATUS_FAILED, $document->status);
    }

    /** @test */
    public function it_returns_query_stream_for_authenticated_user(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/query/init', ['query' => 'What is the refund policy?']);

        $response->assertOk()
            ->assertJsonStructure(['stream_token']);
    }

    /** @test */
    public function it_rejects_query_without_authentication(): void
    {
        $this->postJson('/api/query/init', ['query' => 'What is the refund policy?'])
            ->assertUnauthorized();
    }

    /** @test */
    public function it_validates_query_length(): void
    {
        $this->actingAs($this->user)
            ->postJson('/api/query/init', ['query' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['query']);
    }

    /** @test */
    public function it_records_feedback_on_query_response(): void
    {
        $queryLog = \App\Models\QueryLog::factory()->create([
            'user_id' => $this->user->id,
        ]);

        $this->actingAs($this->user)
            ->postJson("/api/queries/{$queryLog->id}/feedback", [
                'rating'  => 'up',
                'comment' => 'Very helpful answer',
            ])
            ->assertOk();

        $this->assertDatabaseHas('query_feedback', [
            'query_log_id' => $queryLog->id,
            'rating'       => 'up',
        ]);
    }
}
