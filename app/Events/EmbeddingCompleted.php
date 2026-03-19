<?php

namespace App\Events;

use App\Models\Document;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EmbeddingCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Document $document,
        public readonly int $chunkCount,
    ) {}
}
