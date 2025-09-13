<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Like;
use Illuminate\Validation\Rule;

class LikeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json(Like::with(['image','user'])->paginate(20));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'image_id' => 'required|integer|exists:images,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);
        $like = Like::create($validated);
        return response()->json($like, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $like = Like::with(['image','user'])->findOrFail($id);
        return response()->json($like);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $like = Like::findOrFail($id);
        $validated = $request->validate([
            'image_id' => 'sometimes|integer|exists:images,id',
            'user_id' => 'sometimes|integer|exists:users,id',
        ]);
        $like->update($validated);
        return response()->json($like);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $like = Like::findOrFail($id);
        $like->delete();
        return response()->json(['message' => 'Deleted']);
    }

    /**
     * Like an image (toggle like)
     */
    public function likeImage(Request $request, $imageId)
    {
        $user = $request->user();

        // Check if already liked
        $existingLike = Like::where('image_id', $imageId)
                           ->where('user_id', $user->id)
                           ->first();

        if ($existingLike) {
            // Already liked, so unlike
            $existingLike->delete();
            $liked = false;
        } else {
            // Not liked, so like it
            Like::create([
                'image_id' => $imageId,
                'user_id' => $user->id,
            ]);
            $liked = true;
        }

        // Get updated like count
        $likesCount = Like::where('image_id', $imageId)->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'liked' => $liked,
                'likes_count' => $likesCount
            ]
        ]);
    }

    /**
     * Unlike an image (explicit unlike)
     */
    public function unlikeImage(Request $request, $imageId)
    {
        $user = $request->user();

        $like = Like::where('image_id', $imageId)
                   ->where('user_id', $user->id)
                   ->first();

        if ($like) {
            $like->delete();
        }

        // Get updated like count
        $likesCount = Like::where('image_id', $imageId)->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'liked' => false,
                'likes_count' => $likesCount
            ]
        ]);
    }
}
