<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;

class CheckUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check and create test users for CloneFest';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Checking existing users:');
        $this->info('=======================');

        $users = User::all();

        if ($users->count() > 0) {
            foreach ($users as $user) {
                $this->line("Email: {$user->email}, Role: {$user->role}");
            }
        } else {
            $this->line("No users found.");
        }

        $this->info("\nCreating test users if they don't exist...");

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

        $this->info("✓ Editor user: {$editor->email}");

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

        $this->info("✓ Admin user: {$admin->email}");

        $this->info("\nTest users ready!");

        return 0;
    }
}
