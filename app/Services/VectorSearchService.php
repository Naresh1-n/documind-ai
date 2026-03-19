<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * VectorSearchService
 *
 * Provides cosine similarity search over pgvector stored embeddings.
 *
 * Architecture Decision — Custom Scout Engine over Elasticsearch:
 *   pgvector gives us semantic vector search inside the same PostgreSQL
 *   database we already run. Elasticsearch would require separate infra,
 *   operational overhead, and index sync jobs. At this document volume
 *   (<100k chunks), pgvector with an ivfflat index outperforms keyword
 *   search and costs zero additional infrastructure.
 */
class VectorSearchService
{
    /**
     * Find the most similar chunks to a query vector using cosine similarity.
     *
     * Uses pgvector's <=> operator (cosine distance) with an ivfflat index.
     * Cosine similarity = 1 - cosine_distance, so we invert the distance.
     *
     * @param  array<float> $vector     1536-dim embedding from OpenAI
     * @param  int          $limit      Maximum results to return
     * @param  float        $minScore   Minimum similarity threshold (0–1)
     * @return array<array{document_name: string, content: string, similarity: float, chunk_index: int}>
     */
    public function findSimilar(array $vector, int $limit = 5, float $minScore = 0.7): array
    {
        $vectorStr = '[' . implode(',', $vector) . ']';

        $results = DB::select(
            <<<SQL
            SELECT
                dc.id,
                dc.chunk_index,
                dc.content,
                dc.token_count,
                d.name        AS document_name,
                d.id          AS document_id,
                1 - (dc.embedding <=> :vector::vector) AS similarity
            FROM   document_chunks dc
            JOIN   documents       d  ON d.id = dc.document_id
            WHERE  d.status = 'ready'
              AND  1 - (dc.embedding <=> :vector2::vector) >= :min_score
            ORDER  BY dc.embedding <=> :vector3::vector
            LIMIT  :limit
            SQL,
            [
                'vector'    => $vectorStr,
                'vector2'   => $vectorStr,
                'vector3'   => $vectorStr,
                'min_score' => $minScore,
                'limit'     => $limit,
            ]
        );

        return array_map(fn($r) => [
            'id'            => $r->id,
            'chunk_index'   => $r->chunk_index,
            'content'       => $r->content,
            'token_count'   => $r->token_count,
            'document_name' => $r->document_name,
            'document_id'   => $r->document_id,
            'similarity'    => (float) $r->similarity,
        ], $results);
    }

    /**
     * Find documents similar to a given document chunk.
     * Used for "Related Documents" feature.
     *
     * @return array<array{document_name: string, similarity: float}>
     */
    public function findRelatedDocuments(int $chunkId, int $limit = 3): array
    {
        $results = DB::select(
            <<<SQL
            SELECT
                d.id,
                d.name        AS document_name,
                AVG(1 - (dc.embedding <=> source.embedding)) AS avg_similarity
            FROM   document_chunks dc
            JOIN   documents       d      ON d.id = dc.document_id
            CROSS  JOIN LATERAL (
                SELECT embedding FROM document_chunks WHERE id = :chunk_id
            ) source
            WHERE  dc.document_id != (
                SELECT document_id FROM document_chunks WHERE id = :chunk_id2
            )
            GROUP  BY d.id, d.name
            ORDER  BY avg_similarity DESC
            LIMIT  :limit
            SQL,
            ['chunk_id' => $chunkId, 'chunk_id2' => $chunkId, 'limit' => $limit]
        );

        return array_map(fn($r) => [
            'document_id'   => $r->id,
            'document_name' => $r->document_name,
            'similarity'    => round((float) $r->avg_similarity, 3),
        ], $results);
    }
}
