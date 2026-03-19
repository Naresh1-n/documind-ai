<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the full DocuMind schema:
 *   - documents        : uploaded files + processing state
 *   - document_chunks  : text chunks with pgvector embeddings
 *   - query_logs       : user query history + LLM responses
 *   - query_feedback   : thumbs up/down for answer quality
 *
 * Performance notes:
 *   - document_chunks uses an ivfflat index on the embedding column
 *     for fast approximate nearest-neighbour search (pgvector)
 *   - composite index on (document_id, chunk_index) for ordered retrieval
 *   - query_logs indexed on (user_id, created_at) for paginated history
 */
return new class extends Migration
{
    public function up(): void
    {
        // Enable pgvector extension (requires PostgreSQL + pgvector installed)
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('file_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])
                  ->default('pending');
            $table->unsignedInteger('chunk_count')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            $table->unsignedInteger('token_count')->default(0);
            $table->timestamps();

            $table->index(['document_id', 'chunk_index']);
        });

        // pgvector column — must be added via raw SQL (Blueprint doesn't support it)
        // 1536 dimensions = OpenAI text-embedding-3-small output size
        DB::statement('ALTER TABLE document_chunks ADD COLUMN embedding vector(1536)');

        // ivfflat index for approximate nearest-neighbour cosine search
        // lists=100 is appropriate for up to ~1M vectors; tune upward for larger sets
        DB::statement(
            'CREATE INDEX document_chunks_embedding_idx
             ON document_chunks
             USING ivfflat (embedding vector_cosine_ops)
             WITH (lists = 100)'
        );

        Schema::create('query_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('query');
            $table->text('response')->nullable();
            $table->unsignedTinyInteger('chunks_used')->default(0);
            $table->decimal('avg_similarity', 5, 4)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('query_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('query_log_id')->constrained()->cascadeOnDelete();
            $table->enum('rating', ['up', 'down']);
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique('query_log_id'); // one feedback per query
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('query_feedback');
        Schema::dropIfExists('query_logs');
        Schema::dropIfExists('document_chunks');
        Schema::dropIfExists('documents');
        DB::statement('DROP EXTENSION IF EXISTS vector');
    }
};
