<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UpdateUserPassword extends Command
{
    protected $signature = 'user:password {user_id} {password}';
    protected $description = 'Update a user password';

    public function handle()
    {
        $userId = $this->argument('user_id');
        $password = $this->argument('password');

        $user = User::find($userId);
        if (!$user) {
            $this->error("User with ID {$userId} not found");
            return 1;
        }

        $user->password = Hash::make($password);
        $user->save();

        $this->info("Password updated for user: {$user->email} (ID: {$user->id})");
        return 0;
    }
}
