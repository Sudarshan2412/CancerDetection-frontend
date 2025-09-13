<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \App\Models\User::create([
            'name' => 'Admin User',
            'email' => 'admin@clonefest.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        \App\Models\User::create([
            'name' => 'Editor User',
            'email' => 'editor@clonefest.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role' => 'editor',
            'email_verified_at' => now(),
        ]);

        \App\Models\User::create([
            'name' => 'Visitor User',
            'email' => 'visitor@clonefest.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role' => 'visitor',
            'email_verified_at' => now(),
        ]);
    }
}
