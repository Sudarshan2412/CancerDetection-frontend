<?php

require_once 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';

use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Reset password for test user
$user = User::where('email', 'test@example.com')->first();
if ($user) {
    $user->password = Hash::make('password123');
    $user->save();
    echo "Password updated for: " . $user->email . "\n";
} else {
    echo "User not found\n";
}
