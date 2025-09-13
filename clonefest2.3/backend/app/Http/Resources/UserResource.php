<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($this->shouldShowEmail($request), $this->email),
            'role' => $this->role,
            'status' => $this->status,
            'permissions' => [
                'can_upload' => $this->canUpload(),
                'can_moderate' => $this->canModerate(),
                'can_admin' => $this->isAdmin(),
                'can_edit' => $this->canEdit(),
                'can_delete' => $this->canDelete(),
            ],
            'statistics' => $this->when($this->shouldShowStatistics($request), [
                'images_count' => $this->whenCounted('images'),
                'albums_count' => $this->whenCounted('albums'),
                'comments_count' => $this->whenCounted('comments'),
                'likes_count' => $this->whenCounted('likes'),
            ]),
            'timestamps' => [
                'email_verified_at' => $this->email_verified_at?->format('Y-m-d H:i:s'),
                'last_login_at' => $this->when($this->shouldShowPrivateData($request), $this->last_login_at?->format('Y-m-d H:i:s')),
                'created_at' => $this->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            ],
        ];
    }

    /**
     * Determine if email should be shown
     */
    protected function shouldShowEmail(Request $request): bool
    {
        $user = $request->user();

        // Show if it's the user's own profile or if requester is admin
        return $user && ($user->id === $this->id || $user->isAdmin());
    }

    /**
     * Determine if statistics should be shown
     */
    protected function shouldShowStatistics(Request $request): bool
    {
        $user = $request->user();

        // Show if it's the user's own profile or if requester is admin/editor
        return $user && ($user->id === $this->id || $user->canModerate());
    }

    /**
     * Determine if private data should be shown
     */
    protected function shouldShowPrivateData(Request $request): bool
    {
        $user = $request->user();

        // Show if it's the user's own profile or if requester is admin
        return $user && ($user->id === $this->id || $user->isAdmin());
    }
}
