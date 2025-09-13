<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Image;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_images(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/images', [
                'filename' => 'test.jpg',
                'storage_path' => '/uploads/test.jpg',
                'mime_type' => 'image/jpeg',
                'privacy' => 'public'
            ]);

        $response->assertStatus(201);
    }

    public function test_editor_can_create_images(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);

        $response = $this->actingAs($editor, 'sanctum')
            ->postJson('/api/images', [
                'filename' => 'test.jpg',
                'storage_path' => '/uploads/test.jpg',
                'mime_type' => 'image/jpeg',
                'privacy' => 'public'
            ]);

        $response->assertStatus(201);
    }

    public function test_visitor_cannot_create_images(): void
    {
        $visitor = User::factory()->create(['role' => 'visitor']);

        $response = $this->actingAs($visitor, 'sanctum')
            ->postJson('/api/images', [
                'filename' => 'test.jpg',
                'storage_path' => '/uploads/test.jpg',
                'mime_type' => 'image/jpeg',
                'privacy' => 'public'
            ]);

        $response->assertStatus(403);
    }

    public function test_user_can_only_edit_own_images(): void
    {
        $user1 = User::factory()->create(['role' => 'editor']);
        $user2 = User::factory()->create(['role' => 'editor']);

        $image = Image::factory()->create([
            'uploaded_by' => $user1->id,
            'privacy' => 'public'
        ]);

        // User1 can edit their own image
        $response = $this->actingAs($user1, 'sanctum')
            ->putJson("/api/images/{$image->id}", [
                'title' => 'Updated title'
            ]);
        $response->assertStatus(200);

        // User2 cannot edit user1's image
        $response = $this->actingAs($user2, 'sanctum')
            ->putJson("/api/images/{$image->id}", [
                'title' => 'Hacked title'
            ]);
        $response->assertStatus(403);
    }

    public function test_admin_can_edit_any_image(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'editor']);

        $image = Image::factory()->create([
            'uploaded_by' => $user->id,
            'privacy' => 'public'
        ]);

        $response = $this->actingAs($admin, 'sanctum')
            ->putJson("/api/images/{$image->id}", [
                'title' => 'Admin updated title'
            ]);

        $response->assertStatus(200);
    }
}
