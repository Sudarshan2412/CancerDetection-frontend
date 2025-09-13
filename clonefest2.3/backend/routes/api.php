<?php
// Consolidated imports must appear before any route definitions
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\PaletteController;
use App\Http\Controllers\ViewController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ApiDocsController;

// API utility routes
Route::get('health', [ApiDocsController::class, 'health']);
Route::get('version', [ApiDocsController::class, 'version']);
Route::get('rate-limit', [ApiDocsController::class, 'rateLimit']);

// Authentication routes (stateless API)
Route::post('auth/register', [AuthController::class, 'register']);
Route::post('auth/login', [AuthController::class, 'login']);
Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('auth/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/profile', [AuthController::class, 'profile']);
    Route::put('auth/profile', [AuthController::class, 'updateProfile']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);
});

// Public routes (no authentication required)
Route::get('images', [ImageController::class, 'index']); // Public images visible to all
Route::get('images/search', [ImageController::class, 'search']); // Advanced search
Route::get('images/search/suggestions', [ImageController::class, 'searchSuggestions']); // Search autocomplete
Route::get('images/{image}', [ImageController::class, 'show']); // Public images visible to all
Route::get('images/{image}/thumbnail/{size}', [ImageController::class, 'thumbnail']); // Optimized thumbnails

// Album routes - reading is public, writing requires authentication
Route::get('albums', [AlbumController::class, 'index']); // Public albums visible to all
Route::get('albums/{album}', [AlbumController::class, 'show']); // Public albums visible to all
Route::get('albums/{album}/images', [AlbumController::class, 'getImages']); // Get album images

// Protected routes requiring authentication
Route::middleware('auth:sanctum')->group(function () {
    // Image upload - allow all authenticated users
    Route::post('images', [ImageController::class, 'store']);
    Route::post('images/upload', [ImageController::class, 'upload']); // New file upload endpoint

    // Image management - editors and admins can edit
    Route::middleware('role:editor')->group(function () {
        Route::put('images/{image}', [ImageController::class, 'update']);
        Route::patch('images/{image}', [ImageController::class, 'update']);
    });

    // Upload progress tracking (for future WebSocket implementation)
    Route::get('images/upload/{uploadId}/progress', [ImageController::class, 'uploadProgress']);

    // Image likes - specific routes for frontend compatibility
    Route::post('images/{image}/like', [LikeController::class, 'likeImage']);
    Route::delete('images/{image}/like', [LikeController::class, 'unlikeImage']);

    // Deletion requires admin or ownership (handled in policy)
    Route::delete('images/{image}', [ImageController::class, 'destroy']);

    // Album management - authenticated routes
    Route::post('albums', [AlbumController::class, 'store']); // Create album
    Route::put('albums/{album}', [AlbumController::class, 'update']); // Update album
    Route::patch('albums/{album}', [AlbumController::class, 'update']); // Update album
    Route::delete('albums/{album}', [AlbumController::class, 'destroy']); // Delete album

    // Album-image relationship management
    Route::post('albums/{album}/images', [AlbumController::class, 'addImage']); // Add image to album
    Route::delete('albums/{album}/images', [AlbumController::class, 'removeImage']); // Remove image from album

    // Other resources with role-based access
    Route::apiResource('tags', TagController::class);
    Route::apiResource('comments', CommentController::class);
    Route::apiResource('likes', LikeController::class);
    Route::apiResource('palettes', PaletteController::class);
    Route::apiResource('views', ViewController::class);

    // User management - admin only
    Route::middleware('role:admin')->group(function () {
        Route::apiResource('users', UserController::class);
    });
});

// Explicit fallback for unmatched API routes returning JSON (avoid HTML welcome page)
Route::fallback(function() {
    return response()->json([
        'message' => 'Endpoint not found',
        'status' => 404
    ], 404);
});
