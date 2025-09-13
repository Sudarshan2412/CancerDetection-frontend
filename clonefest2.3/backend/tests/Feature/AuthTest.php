<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AuthTest extends TestCase
{
    // RefreshDatabase included from base, extra here for clarity/intellisense
    use RefreshDatabase;
    public function test_user_can_register_and_get_token(): void
    {
        $email = 'tester+' . Str::uuid() . '@example.com';

        $response = $this->postJson('/api/register', [
            'name' => 'Tester',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure([
                     'access_token',
                     'token_type',
                     'user' => ['id','name','email']
                 ])
                 ->assertJsonPath('user.email', $email);
    }

    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure([
                     'access_token',
                     'token_type',
                     'user' => ['id','name','email']
                 ])
                 ->assertJsonPath('user.id', $user->id);
    }
}
