<?php

require_once 'vendor/autoload.php';

// Bootstrap Laravel
$app = require_once 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Create a test user
$user = User::firstOrCreate(
    ['email' => 'test@example.com'],
    [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => Hash::make('password'),
        'email_verified_at' => now(),
        'role' => 'editor', // Give editor permissions
    ]
);

echo "Test user created/found:\n";
echo "Email: test@example.com\n";
echo "Password: password\n";
echo "Role: {$user->role}\n";
echo "ID: {$user->id}\n";

// Debug password verification
echo "Password hash: " . substr($user->password, 0, 50) . "...\n";
echo "Password check result: " . (Hash::check('password', $user->password) ? 'PASS' : 'FAIL') . "\n";
