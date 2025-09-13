<?php

/**
 * Simple API Documentation Test Script
 * Tests the API documentation endpoints to ensure they're working correctly
 */

echo "=== CloneFest API Documentation Test ===\n\n";

$baseUrl = 'http://127.0.0.1:8001';

// Test endpoints
$endpoints = [
    '/api/version' => 'API Version Information',
    '/api/health' => 'Health Check',
    '/api/rate-limit' => 'Rate Limit Information',
    '/api-docs.json' => 'OpenAPI Specification',
];

foreach ($endpoints as $endpoint => $description) {
    echo "Testing: $description ($endpoint)\n";

    $url = $baseUrl . $endpoint;
    $context = stream_context_create([
        'http' => [
            'timeout' => 5,
            'method' => 'GET',
            'header' => 'Accept: application/json'
        ]
    ]);

    $response = @file_get_contents($url, false, $context);

    if ($response === false) {
        echo "  ❌ Failed to connect to $url\n";
    } else {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            echo "  ✅ Success - JSON response received\n";
            if ($endpoint === '/api/version') {
                echo "     Version: " . ($data['version'] ?? 'Unknown') . "\n";
            } elseif ($endpoint === '/api/health') {
                echo "     Status: " . ($data['status'] ?? 'Unknown') . "\n";
            }
        } else {
            echo "  ✅ Success - Response received (not JSON)\n";
        }
    }
    echo "\n";
}

// Test documentation page
echo "Testing: API Documentation Page (/docs)\n";
$docsUrl = $baseUrl . '/docs';
$docsContext = stream_context_create([
    'http' => [
        'timeout' => 5,
        'method' => 'GET',
        'header' => 'Accept: text/html'
    ]
]);

$docsResponse = @file_get_contents($docsUrl, false, $docsContext);
if ($docsResponse === false) {
    echo "  ❌ Failed to connect to docs page\n";
} else {
    if (strpos($docsResponse, 'swagger') !== false || strpos($docsResponse, 'CloneFest API') !== false) {
        echo "  ✅ Success - Documentation page loaded\n";
    } else {
        echo "  ⚠️  Warning - Page loaded but may not be Swagger UI\n";
    }
}

echo "\n=== Test Complete ===\n";
echo "Visit http://127.0.0.1:8001/docs to view the interactive API documentation\n";
