<?php

namespace App\Services;

use App\Models\Document;
use App\Models\QueryLog;
use Illuminate\Support\Facades\Cache;
use OpenAI\Laravel\Facades\OpenAI;

/**
 * RAGService — Retrieval-Augmented Generation
 *
 * Retrieves semantically relevant document chunks via cosine similarity,
 * constructs a grounded prompt, and streams the GPT-4o response via SSE.
 *
 * Architecture Decision — SSE over WebSocket:
 *   LLM output is strictly unidirectional (server → client).
 *   SSE is simpler, HTTP/2 compatible, auto-reconnects, and requires
 *   no separate WebSocket server or upgrade handshake overhead.
 */
class RAGService
{
    private const RETRIEVAL_LIMIT   = 5;     // top-k chunks to retrieve
    private const MIN_SCORE         = 0.72;  // cosine similarity threshold
    private const CONTEXT_MAX_CHARS = 6000;  // stay within GPT-4o context window
    private const CACHE_TTL         = 3600;  // 1hr cache for identical queries

    public function __construct(
        private readonly VectorSearchService $vectorSearch,
    ) {}

    /**
     * Answer a query using RAG, streaming the response via SSE.
     *
     * Sets appropriate SSE headers and flushes tokens as they arrive
     * from the OpenAI streaming API. React's EventSource handles reconnection.
     *
     * @param string $query     Natural language query from user
     * @param int    $userId    For query logging and feedback tracking
     */
    public function streamAnswer(string $query, int $userId): void
    {
        // SSE headers — must be set before any output
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no'); // Nginx: disable response buffering

        // Retrieve relevant chunks
        $chunks = $this->retrieveContext($query);

        if (empty($chunks)) {
            $this->sendSSEEvent('error', json_encode([
                'message' => 'No relevant documents found for this query.',
            ]));
            $this->sendSSEEvent('done', '');
            return;
        }

        // Build grounded context string
        $context = $this->buildContext($chunks);

        // Log query for analytics + feedback tracking
        $queryLog = QueryLog::create([
            'user_id'        => $userId,
            'query'          => $query,
            'chunks_used'    => count($chunks),
            'avg_similarity' => collect($chunks)->avg('similarity'),
        ]);

        // Send retrieved sources to client before streaming answer
        $this->sendSSEEvent('sources', json_encode(
            collect($chunks)->map(fn($c) => [
                'document_name' => $c['document_name'],
                'chunk_index'   => $c['chunk_index'],
                'similarity'    => round($c['similarity'], 3),
                'excerpt'       => substr($c['content'], 0, 150) . '...',
            ])->toArray()
        ));

        // Stream GPT-4o response
        $fullResponse = '';

        $stream = OpenAI::chat()->createStreamed([
            'model'       => 'gpt-4o',
            'max_tokens'  => 1024,
            'temperature' => 0.2, // lower = more factual, less hallucination
            'messages'    => [
                [
                    'role'    => 'system',
                    'content' => $this->buildSystemPrompt(),
                ],
                [
                    'role'    => 'user',
                    'content' => $this->buildUserPrompt($query, $context),
                ],
            ],
        ]);

        foreach ($stream as $response) {
            $token = $response->choices[0]->delta->content ?? '';

            if ($token !== '') {
                $fullResponse .= $token;
                $this->sendSSEEvent('token', json_encode(['text' => $token]));
            }
        }

        // Persist the full response for feedback loop
        $queryLog->update([
            'response'     => $fullResponse,
            'responded_at' => now(),
        ]);

        $this->sendSSEEvent('done', json_encode(['query_log_id' => $queryLog->id]));
    }

    /**
     * Retrieve top-k document chunks by cosine similarity to query embedding.
     *
     * Results are cached for 1 hour per query string to avoid redundant
     * embedding + DB calls for repeated questions.
     *
     * @return array<array{document_name: string, content: string, similarity: float, chunk_index: int}>
     */
    private function retrieveContext(string $query): array
    {
        $cacheKey = 'rag_context_' . md5($query);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($query) {
            $queryVector = $this->embedQuery($query);

            return $this->vectorSearch->findSimilar(
                vector:    $queryVector,
                limit:     self::RETRIEVAL_LIMIT,
                minScore:  self::MIN_SCORE,
            );
        });
    }

    /**
     * Embed the user query using OpenAI embeddings.
     * Uses the same model as ingestion — critical for vector space consistency.
     *
     * @return array<float>
     */
    private function embedQuery(string $query): array
    {
        $response = OpenAI::embeddings()->create([
            'model' => 'text-embedding-3-small',
            'input' => $query,
        ]);

        return $response->embeddings[0]->embedding;
    }

    /**
     * Build grounded context string from retrieved chunks.
     * Truncates at CONTEXT_MAX_CHARS to stay within GPT-4o limits.
     */
    private function buildContext(array $chunks): string
    {
        $context = '';

        foreach ($chunks as $i => $chunk) {
            $entry = sprintf(
                "[Source %d — %s (similarity: %.2f)]\n%s\n\n",
                $i + 1,
                $chunk['document_name'],
                $chunk['similarity'],
                $chunk['content']
            );

            if (strlen($context) + strlen($entry) > self::CONTEXT_MAX_CHARS) {
                break;
            }

            $context .= $entry;
        }

        return trim($context);
    }

    private function buildSystemPrompt(): string
    {
        return <<<PROMPT
You are DocuMind, an intelligent document assistant. Answer questions using ONLY the provided document context.

Rules:
- Base your answer strictly on the provided context — do not use external knowledge
- If the context does not contain enough information, say so explicitly
- Cite the source document name when making specific claims
- Be concise and precise — avoid padding or repetition
- Use markdown formatting for clarity when appropriate
PROMPT;
    }

    private function buildUserPrompt(string $query, string $context): string
    {
        return <<<PROMPT
Context from documents:

{$context}

Question: {$query}

Answer based only on the context above:
PROMPT;
    }

    /**
     * Write a Server-Sent Event to the output buffer and flush immediately.
     * Each event follows the SSE spec: "event: {type}\ndata: {data}\n\n"
     */
    private function sendSSEEvent(string $event, string $data): void
    {
        echo "event: {$event}\n";
        echo "data: {$data}\n\n";
        ob_flush();
        flush();
    }
}
