<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\QueryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| DocuMind AI — API Routes
|--------------------------------------------------------------------------
|
| All routes protected by Sanctum token authentication.
| Rate limiting applied per user to prevent OpenAI cost abuse.
|
*/

Route::middleware(['auth:sanctum'])->group(function () {

    // ── Documents ──────────────────────────────────────────────
    Route::apiResource('documents', DocumentController::class);

    // ── Query / RAG ────────────────────────────────────────────
    Route::prefix('query')->group(function () {
        // Step 1: POST to get a short-lived stream token (30s TTL)
        Route::post('init', [QueryController::class, 'init'])
            ->middleware('throttle:30,1'); // 30 queries per minute per user

        // Step 2: GET SSE stream using the token
        Route::get('stream', [QueryController::class, 'stream']);
    });

    // ── Query history & feedback ───────────────────────────────
    Route::get('queries',                           [QueryController::class, 'history']);
    Route::post('queries/{queryLog}/feedback',      [QueryController::class, 'feedback']);

});
