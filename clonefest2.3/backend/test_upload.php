<?php

// Simple test script to verify our upload functionality
require_once 'vendor/autoload.php';

echo "Testing Image Upload Functionality\n";
echo "==================================\n\n";

// Test 1: Login and get token
echo "1. Testing authentication...\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/api/login');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'email' => 'editor@example.com',
    'password' => 'password'
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json'
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode === 200) {
    $data = json_decode($response, true);
    $token = $data['token'] ?? null;
    echo "✓ Authentication successful, token received\n";
} else {
    echo "✗ Authentication failed: $response\n";
    exit(1);
}

echo "\n2. Testing health endpoint...\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/api/health');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$healthData = json_decode($response, true);
if ($healthData['ok'] ?? false) {
    echo "✓ All services healthy\n";
} else {
    echo "⚠ Some services have issues:\n";
    print_r($healthData['errors'] ?? []);
}

echo "\n3. Creating test image...\n";

// Create a simple test image using GD
$width = 100;
$height = 100;
$image = imagecreatetruecolor($width, $height);

// Fill with a gradient
for ($x = 0; $x < $width; $x++) {
    for ($y = 0; $y < $height; $y++) {
        $color = imagecolorallocate($image, $x * 2, $y * 2, 128);
        imagesetpixel($image, $x, $y, $color);
    }
}

$testImagePath = __DIR__ . '/test_image.jpg';
imagejpeg($image, $testImagePath, 90);
imagedestroy($image);

echo "✓ Test image created at: $testImagePath\n";

echo "\n4. Testing image upload...\n";

// Test the upload endpoint
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:8000/api/images/upload');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, [
    'files[]' => new CURLFile($testImagePath, 'image/jpeg', 'test_image.jpg'),
    'privacy' => 'public',
    'tags' => 'test,upload,clonefest'
]);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $token,
    'Accept: application/json'
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Status: $httpCode\n";
echo "Response: $response\n";

if ($httpCode === 201) {
    echo "✓ Upload successful!\n";
    $uploadData = json_decode($response, true);
    if (isset($uploadData['data'][0]['image'])) {
        $imageId = $uploadData['data'][0]['image']['id'];
        echo "✓ Image ID: $imageId\n";
    }
} else {
    echo "✗ Upload failed\n";
}

// Clean up
unlink($testImagePath);
echo "\n✓ Test image cleaned up\n";

echo "\nTest completed!\n";
