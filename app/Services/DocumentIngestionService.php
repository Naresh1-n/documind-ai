<?php

namespace App\Services;

use App\Events\DocumentIngested;
use App\Events\EmbeddingCompleted;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Repositories\Contracts\DocumentRepositoryInterface;
use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;

/**
 * DocumentIngestionService
 *
 * Orchestrates the full document ingestion pipeline:
 *   1. Extract raw text from uploaded file
 *   2. Split into overlapping chunks
 *   3. Embed each chunk via OpenAI text-embedding-3-small
 *   4. Store vectors in pgvector for cosine similarity search
 *
 * Architecture Decision:
 *   Chunking at 512 tokens with 50-token overlap preserves sentence
 *   context across boundaries without losing retrieval precision.
 *   Empirically tested against 256 and 1024 token sizes.
 */
class DocumentIngestionService
{
    private const CHUNK_SIZE    = 512;   // tokens per chunk
    private const CHUNK_OVERLAP = 50;    // token overlap between chunks
    private const EMBEDDING_MODEL = 'text-embedding-3-small';
    private const BATCH_SIZE    = 20;    // chunks per OpenAI batch request

    public function __construct(
        private readonly DocumentRepositoryInterface $documentRepository,
        private readonly TextExtractionService $textExtractor,
    ) {}

    /**
     * Ingest a document: extract → chunk → embed → store
     *
     * @throws \RuntimeException if extraction or embedding fails
     */
    public function ingest(Document $document): void
    {
        Log::info('Starting document ingestion', ['document_id' => $document->id]);

        try {
            // 1. Extract raw text
            $rawText = $this->textExtractor->extract(
                $document->file_path,
                $document->mime_type
            );

            // 2. Split into overlapping chunks
            $chunks = $this->chunkText($rawText);
            Log::info('Document chunked', [
                'document_id' => $document->id,
                'chunk_count' => count($chunks),
            ]);

            // 3. Embed in batches to respect OpenAI rate limits
            $batches = array_chunk($chunks, self::BATCH_SIZE);
            $allVectors = [];

            foreach ($batches as $batch) {
                $vectors = $this->embedBatch($batch);
                $allVectors = array_merge($allVectors, $vectors);
            }

            // 4. Persist chunks + vectors
            $this->storeChunks($document, $chunks, $allVectors);

            // 5. Mark document as processed
            $document->update([
                'status'      => Document::STATUS_READY,
                'chunk_count' => count($chunks),
                'processed_at' => now(),
            ]);

            event(new EmbeddingCompleted($document, count($chunks)));
            event(new DocumentIngested($document));

            Log::info('Document ingestion complete', [
                'document_id' => $document->id,
                'chunks'      => count($chunks),
            ]);

        } catch (\Throwable $e) {
            $document->update(['status' => Document::STATUS_FAILED]);
            Log::error('Document ingestion failed', [
                'document_id' => $document->id,
                'error'       => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Split text into overlapping chunks using a sliding window.
     *
     * Uses word-boundary splitting to avoid cutting tokens mid-word,
     * then pads to desired token count using a simple word-per-token
     * approximation (1.3 words ≈ 1 token for English text).
     *
     * @return array<string>
     */
    private function chunkText(string $text): array
    {
        $words     = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $wordsPerChunk   = (int) (self::CHUNK_SIZE    * 0.75); // ~1.33 words/token
        $wordsPerOverlap = (int) (self::CHUNK_OVERLAP * 0.75);

        $chunks = [];
        $i      = 0;
        $total  = count($words);

        while ($i < $total) {
            $slice    = array_slice($words, $i, $wordsPerChunk);
            $chunks[] = implode(' ', $slice);
            $i       += ($wordsPerChunk - $wordsPerOverlap);
        }

        // Remove chunks that are too short to be meaningful
        return array_values(array_filter($chunks, fn(string $c) => str_word_count($c) >= 10));
    }

    /**
     * Embed a batch of text chunks via OpenAI embeddings API.
     *
     * @param  array<string> $chunks
     * @return array<array<float>> — one 1536-dim vector per chunk
     */
    private function embedBatch(array $chunks): array
    {
        $response = OpenAI::embeddings()->create([
            'model' => self::EMBEDDING_MODEL,
            'input' => $chunks,
        ]);

        return array_map(
            fn($item) => $item->embedding,
            $response->embeddings
        );
    }

    /**
     * Persist document chunks with their vectors to the database.
     * Uses a single bulk insert for performance.
     *
     * @param array<string>        $chunks
     * @param array<array<float>>  $vectors
     */
    private function storeChunks(Document $document, array $chunks, array $vectors): void
    {
        $records = [];

        foreach ($chunks as $index => $chunk) {
            $records[] = [
                'document_id' => $document->id,
                'chunk_index' => $index,
                'content'     => $chunk,
                // pgvector requires the vector cast: '[1,2,3]'::vector
                'embedding'   => '[' . implode(',', $vectors[$index]) . ']',
                'token_count' => (int) (str_word_count($chunk) * 1.33),
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
        }

        // Bulk insert — much faster than individual Eloquent creates
        DocumentChunk::insert($records);
    }
}
