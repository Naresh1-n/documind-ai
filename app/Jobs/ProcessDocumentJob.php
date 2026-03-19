<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentIngestionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * ProcessDocumentJob
 *
 * Async job dispatched when a document is uploaded.
 * Runs on the 'embeddings' queue — highest priority lane in Horizon.
 *
 * Architecture Decision — Priority Queue Lanes:
 *   Embeddings run on high-priority lane to give users fast feedback
 *   after upload. Notification and export jobs run on default/low lanes
 *   so heavy batch work never blocks user-facing operations.
 *
 * Retry strategy: exponential backoff (1min → 5min → 15min) to handle
 * OpenAI rate limiting gracefully without hammering the API.
 */
class ProcessDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 300; // 5 min — large documents can take time

    public function __construct(
        private readonly Document $document
    ) {
        $this->onQueue('embeddings');
    }

    /**
     * Middleware applied before the job runs.
     * ThrottlesExceptions: back off on OpenAI errors without consuming retries.
     * WithoutOverlapping: prevent double-processing the same document.
     */
    public function middleware(): array
    {
        return [
            new ThrottlesExceptions(3, 5),       // 3 exceptions → pause 5 min
            new WithoutOverlapping($this->document->id),
        ];
    }

    public function handle(DocumentIngestionService $ingestionService): void
    {
        $this->document->update(['status' => Document::STATUS_PROCESSING]);
        $ingestionService->ingest($this->document);
    }

    /**
     * Calculate exponential backoff delays between retries.
     * Attempt 1: 60s, Attempt 2: 300s, Attempt 3: 900s
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function failed(\Throwable $exception): void
    {
        $this->document->update(['status' => Document::STATUS_FAILED]);

        \Log::error('ProcessDocumentJob failed permanently', [
            'document_id' => $this->document->id,
            'error'       => $exception->getMessage(),
        ]);
    }
}
