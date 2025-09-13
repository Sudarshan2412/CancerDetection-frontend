<?php

require_once 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';

use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Update password for user 68
$user = User::find(68);
if ($user) {
    $user->password = Hash::make('password123');
    $user->save();
    echo "Password updated for: " . $user->email . " (ID: " . $user->id . ")\n";
} else {
    echo "User not found\n";
}
