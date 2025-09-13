<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Quick test user creation
DB::table('users')->insert([
    'name' => 'Test Like User',
    'email' => 'testlike@example.com',
    'password' => Hash::make('password123'),
    'email_verified_at' => now(),
    'role' => 'user',
    'created_at' => now(),
    'updated_at' => now(),
]);

echo "Test user created: testlike@example.com / password123\n";
