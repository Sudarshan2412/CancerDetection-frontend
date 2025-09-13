<?php

namespace App\Models;

use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'last_login_at',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Check if user is an admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user is an editor
     */
    public function isEditor(): bool
    {
        return $this->role === 'editor';
    }

    /**
     * Check if user is a visitor
     */
    public function isVisitor(): bool
    {
        return $this->role === 'visitor';
    }

    /**
     * Check if user can upload images
     */
    public function canUpload(): bool
    {
        return in_array($this->role, ['admin', 'editor', 'visitor']);
    }

    /**
     * Check if user can edit content
     */
    public function canEdit(): bool
    {
        return in_array($this->role, ['admin', 'editor']);
    }

    /**
     * Check if user can delete content
     */
    public function canDelete(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user can moderate comments
     */
    public function canModerate(): bool
    {
        return in_array($this->role, ['admin', 'editor']);
    }

    /**
     * Get images uploaded by this user
     */
    public function images()
    {
        return $this->hasMany(Image::class, 'uploaded_by');
    }

    /**
     * Get albums created by this user
     */
    public function albums()
    {
        return $this->hasMany(Album::class, 'created_by');
    }

    /**
     * Get comments made by this user
     */
    public function comments()
    {
        return $this->hasMany(Comment::class, 'user_id');
    }

    /**
     * Get likes made by this user
     */
    public function likes()
    {
        return $this->hasMany(Like::class, 'user_id');
    }
}
