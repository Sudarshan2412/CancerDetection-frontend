<?php

require_once 'bootstrap/app.php';

use App\Models\User;

echo "Checking existing users:\n";
echo "=======================\n";

$users = User::all();

if ($users->count() > 0) {
    foreach ($users as $user) {
        echo "Email: {$user->email}, Role: {$user->role}\n";
    }
} else {
    echo "No users found.\n";
}

echo "\nCreating test users if they don't exist...\n";

// Create editor user if it doesn't exist
$editor = User::firstOrCreate(
    ['email' => 'editor@example.com'],
    [
        'name' => 'Test Editor',
        'password' => bcrypt('password'),
        'role' => 'editor',
        'email_verified_at' => now()
    ]
);

echo "✓ Editor user: {$editor->email}\n";

// Create admin user if it doesn't exist
$admin = User::firstOrCreate(
    ['email' => 'admin@example.com'],
    [
        'name' => 'Test Admin',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'email_verified_at' => now()
    ]
);

echo "✓ Admin user: {$admin->email}\n";

echo "\nTest users ready!\n";
