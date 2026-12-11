<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    public function index(): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()->json([
                'application' => config('app.name'),
                'status' => 'online',
                'database' => 'connected',
            ], 200);

        } catch (Throwable $exception) {

            Log::error('Database health check failed', [
                'exception_type' => $exception::class,
            ]);

            return response()->json([
                'application' => config('app.name'),
                'status' => 'degraded',
                'database' => 'disconnected',
            ], 503);
        }
    }
}
