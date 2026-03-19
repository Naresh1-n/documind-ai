<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Health check — used by GitHub Actions post-deploy smoke test and AWS ALB
Route::get('/health', HealthController::class);

// SPA catch-all — React Router handles all other routes client-side
Route::get('/{any}', fn() => view('app'))->where('any', '.*');
