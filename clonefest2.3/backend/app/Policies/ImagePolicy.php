<?php

namespace App\Policies;

use App\Models\Image;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImagePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(?User $user): bool
    {
        return true; // All users (including guests) can view public images
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(?User $user, Image $image): bool
    {
        // All users (including guests) can view public images
        if ($image->privacy === 'public') {
            return true;
        }

        // Only authenticated users can view private/unlisted images
        if (!$user) {
            return false;
        }

        // Only owner, editors, and admins can view private/unlisted images
        return $image->uploaded_by === $user->id || $user->canEdit();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canUpload();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Image $image): bool
    {
        // Owner can edit their own images, editors and admins can edit any
        return $image->uploaded_by === $user->id || $user->canEdit();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Image $image): bool
    {
        // Owner can delete their own images, only admins can delete others'
        return $image->uploaded_by === $user->id || $user->canDelete();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Image $image): bool
    {
        return $user->canDelete();
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Image $image): bool
    {
        return $user->canDelete();
    }
}
