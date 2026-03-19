<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitQueryRequest;
use App\Jobs\ProcessDocumentJob;
use App\Services\RAGService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class QueryController extends Controller
{
    public function __construct(
        private readonly RAGService $ragService,
    ) {}

    /**
     * Stream a RAG answer via Server-Sent Events.
     *
     * The response uses Laravel's streamed response — content is flushed
     * token-by-token as GPT-4o generates it. The React SSE client renders
     * each token immediately, giving zero perceived latency.
     *
     * Route: POST /api/query/stream
     */
    public function stream(SubmitQueryRequest $request): Response
    {
        $query  = $request->validated('query');
        $userId = $request->user()->id;

        return response()->stream(
            callback: function () use ($query, $userId) {
                $this->ragService->streamAnswer($query, $userId);
            },
            status:  200,
            headers: [
                'Content-Type'      => 'text/event-stream',
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
            ]
        );
    }

    /**
     * Get query history for the authenticated user.
     *
     * Route: GET /api/queries
     */
    public function history(Request $request): JsonResponse
    {
        $queries = $request->user()
            ->queryLogs()
            ->with('feedback')
            ->latest()
            ->paginate(20);

        return response()->json($queries);
    }

    /**
     * Record user feedback (thumbs up/down) on a query response.
     * This data is used to fine-tune retrieval thresholds over time.
     *
     * Route: POST /api/queries/{queryLog}/feedback
     */
    public function feedback(Request $request, int $queryLogId): JsonResponse
    {
        $request->validate([
            'rating'  => ['required', 'in:up,down'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $queryLog = $request->user()
            ->queryLogs()
            ->findOrFail($queryLogId);

        $queryLog->feedback()->updateOrCreate(
            ['query_log_id' => $queryLog->id],
            [
                'rating'  => $request->rating,
                'comment' => $request->comment,
            ]
        );

        return response()->json(['message' => 'Feedback recorded.']);
    }
}
