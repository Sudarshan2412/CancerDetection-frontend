<?php

// Simple test to debug authentication
echo "Testing Authentication Debug\n";
echo "============================\n\n";

// Test 1: Check health endpoint first
echo "1. Testing health endpoint...\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/api/health');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_VERBOSE, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "Health endpoint HTTP Code: $httpCode\n";
echo "Health response: $response\n";
echo "cURL error: $curlError\n\n";

// Test 2: Try login with detailed debugging
echo "2. Testing login endpoint...\n";

$loginData = [
    'email' => 'editor@example.com',
    'password' => 'password'
];

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/api/login');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($loginData));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json'
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_VERBOSE, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "Login HTTP Code: $httpCode\n";
echo "Login response: $response\n";
echo "cURL error: $curlError\n\n";

// Test 3: Try different approach - check if server is actually running
echo "3. Testing basic connection...\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "Base URL HTTP Code: $httpCode\n";
echo "Base URL response: " . substr($response, 0, 200) . "...\n";
echo "cURL error: $curlError\n";

echo "\nDebug completed!\n";
