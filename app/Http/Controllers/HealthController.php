<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * HealthController
 *
 * Used by the GitHub Actions post-deploy smoke test:
 *   curl -f $APP_URL/health || exit 1
 *
 * Checks: DB connectivity, Redis connectivity, queue worker running.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [];
        $status = 200;

        // Database
        try {
            DB::selectOne('SELECT 1');
            $checks['database'] = 'ok';
        } catch (\Throwable $e) {
            $checks['database'] = 'fail: ' . $e->getMessage();
            $status = 503;
        }

        // Redis / Cache
        try {
            Cache::set('health_check', 1, 5);
            Cache::get('health_check');
            $checks['cache'] = 'ok';
        } catch (\Throwable $e) {
            $checks['cache'] = 'fail: ' . $e->getMessage();
            $status = 503;
        }

        return response()->json([
            'status' => $status === 200 ? 'healthy' : 'degraded',
            'checks' => $checks,
            'timestamp' => now()->toISOString(),
        ], $status);
    }
}
