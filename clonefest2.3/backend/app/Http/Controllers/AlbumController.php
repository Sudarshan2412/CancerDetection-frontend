<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Album;
use App\Models\Image;
use Illuminate\Validation\Rule;

class AlbumController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Get query parameters
        $userId = $request->query('user_id');
        $search = $request->query('search');

        // Build the base query with image counts
        $query = '
            SELECT a.*, u.name as user_name, u.email as user_email,
                   COALESCE(ai.images_count, 0) as images_count
            FROM albums a
            LEFT JOIN users u ON a.created_by = u.id
            LEFT JOIN (
                SELECT album_id, COUNT(*) as images_count
                FROM album_image
                GROUP BY album_id
            ) ai ON a.id = ai.album_id
            WHERE 1=1
        ';

        $params = [];

        // Add user filter if provided
        if ($userId) {
            $query .= ' AND a.created_by = ?';
            $params[] = $userId;
        }

        // Add search filter if provided
        if ($search) {
            $query .= ' AND (a.title ILIKE ? OR a.description ILIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        $query .= ' ORDER BY a.created_at DESC LIMIT 20';

        // Execute query
        $albums = \DB::select($query, $params);

        // Transform to expected format
        $transformedAlbums = collect($albums)->map(function ($album) {
            return [
                'id' => $album->id,
                'title' => $album->title,
                'description' => $album->description,
                'cover_image' => $album->cover_image,
                'privacy' => $album->privacy,
                'created_at' => $album->created_at,
                'updated_at' => $album->updated_at,
                'user' => [
                    'id' => $album->created_by,
                    'name' => $album->user_name,
                    'email' => $album->user_email,
                ],
                'images' => [],
                'tags' => [],
                'images_count' => (int)$album->images_count,
            ];
        });

        return response()->json([
            'data' => $transformedAlbums,
            'current_page' => 1,
            'per_page' => 20,
            'total' => count($transformedAlbums),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'privacy' => ['required', Rule::in(['public','unlisted','private'])],
        ]);

        // Automatically set the authenticated user as the creator
        $validated['created_by'] = auth()->id();

        $album = Album::create($validated);
        return response()->json($album, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $album = Album::with(['user'])->findOrFail($id);
        return response()->json($album);
    }

    /**
     * Get images for a specific album.
     */
    public function getImages(string $id)
    {
        $album = Album::findOrFail($id);
        $images = $album->images()->with(['uploader'])->get();

        return response()->json([
            'data' => $images,
            'total' => $images->count()
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $album = Album::findOrFail($id);
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'privacy' => ['sometimes', Rule::in(['public','unlisted','private'])],
            'created_by' => 'sometimes|integer|exists:users,id',
        ]);
        $album->update($validated);
        return response()->json($album);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $album = Album::findOrFail($id);
        $album->delete();
        return response()->json(['message' => 'Deleted']);
    }

    /**
     * Add an image to an album.
     */
    public function addImage(Request $request, string $album)
    {
        $validated = $request->validate([
            'image_id' => 'required|integer|exists:images,id',
        ]);

        $albumModel = Album::findOrFail($album);

        // Check if image is already in the album
        if ($albumModel->images()->where('image_id', $validated['image_id'])->exists()) {
            return response()->json(['message' => 'Image is already in this album'], 409);
        }

        $albumModel->images()->attach($validated['image_id']);

        return response()->json([
            'message' => 'Image added to album successfully',
            'data' => ['message' => 'Image added to album successfully']
        ]);
    }

    /**
     * Remove an image from an album.
     */
    public function removeImage(Request $request, string $album)
    {
        $validated = $request->validate([
            'image_id' => 'required|integer|exists:images,id',
        ]);

        $albumModel = Album::findOrFail($album);
        $albumModel->images()->detach($validated['image_id']);

        return response()->json([
            'message' => 'Image removed from album successfully',
            'data' => ['message' => 'Image removed from album successfully']
        ]);
    }
}
