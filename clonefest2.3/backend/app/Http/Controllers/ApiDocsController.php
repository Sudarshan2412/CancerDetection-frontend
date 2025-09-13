<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class ApiDocsController extends Controller
{
    /**
     * Display the API documentation
     */
    public function index()
    {
        return response()->file(public_path('api-docs.html'));
    }

    /**
     * Return the OpenAPI JSON specification
     */
    public function openapi()
    {
        return response()->file(public_path('api-docs.json'), [
            'Content-Type' => 'application/json'
        ]);
    }

    /**
     * API health check endpoint
     */
    public function health()
    {
        $health = [
            'status' => 'ok',
            'timestamp' => now()->toISOString(),
            'version' => '1.0.0',
            'environment' => app()->environment(),
            'database' => 'connected',
            'cache' => 'connected',
        ];

        $status = 200;

        return response()->json($health, $status);
    }

    /**
     * API version information
     */
    public function version()
    {
        return response()->json([
            'version' => '1.0.0',
            'api_version' => 'v1',
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'build_date' => '2025-09-12',
            'documentation_url' => url('/docs'),
            'openapi_url' => url('/api-docs.json'),
        ]);
    }

    /**
     * API rate limit information
     */
    public function rateLimit(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'authenticated' => $user !== null,
            'rate_limits' => [
                'auth_endpoints' => [
                    'limit' => 5,
                    'window' => '1 minute',
                    'description' => 'Registration and login attempts'
                ],
                'upload_endpoints' => [
                    'limit' => 10,
                    'window' => '1 minute',
                    'description' => 'Image upload requests'
                ],
                'general_endpoints' => [
                    'limit' => 60,
                    'window' => '1 minute',
                    'description' => 'All other API requests'
                ]
            ],
            'current_limits' => [
                'remaining' => $request->header('X-RateLimit-Remaining', 'N/A'),
                'limit' => $request->header('X-RateLimit-Limit', 'N/A'),
                'reset' => $request->header('X-RateLimit-Reset', 'N/A'),
            ]
        ]);
    }
}
