<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    /**
     * List all documents for the authenticated user.
     * Route: GET /api/documents
     */
    public function index(Request $request): JsonResponse
    {
        $documents = Document::forUser($request->user()->id)
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => DocumentResource::collection($documents->items()),
            'meta' => [
                'current_page' => $documents->currentPage(),
                'last_page'    => $documents->lastPage(),
                'total'        => $documents->total(),
            ],
        ]);
    }

    /**
     * Upload a new document and dispatch the ingestion job.
     * Route: POST /api/documents
     */
    public function store(UploadDocumentRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store("documents/{$request->user()->id}", 'local');

        $document = Document::create([
            'user_id'   => $request->user()->id,
            'name'      => $request->validated('name') ?? $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'status'    => Document::STATUS_PENDING,
        ]);

        ProcessDocumentJob::dispatch($document);

        return response()->json(
            ['data' => new DocumentResource($document)],
            201
        );
    }

    /**
     * Get a single document with its processing status.
     * Route: GET /api/documents/{document}
     */
    public function show(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        return response()->json(['data' => new DocumentResource($document)]);
    }

    /**
     * Delete a document and all its chunks/vectors.
     * Route: DELETE /api/documents/{document}
     */
    public function destroy(Request $request, Document $document): JsonResponse
    {
        $this->authorize('delete', $document);

        // Delete from storage
        Storage::disk('local')->delete($document->file_path);

        // Cascade deletes chunks via DB foreign key constraint
        $document->delete();

        return response()->json(['message' => 'Document deleted.']);
    }
}
