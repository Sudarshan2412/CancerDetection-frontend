<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Palette;
use Illuminate\Validation\Rule;

class PaletteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json(Palette::with(['image'])->paginate(20));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'colors' => 'required|array',
            'user_id' => 'required|integer|exists:users,id',
            'album_id' => 'nullable|integer|exists:albums,id',
        ]);
        $palette = Palette::create($validated);
        return response()->json($palette, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $palette = Palette::with(['image'])->findOrFail($id);
        return response()->json($palette);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $palette = Palette::findOrFail($id);
        $validated = $request->validate([
            'colors' => 'sometimes|array',
        ]);
        $palette->update($validated);
        return response()->json($palette);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $palette = Palette::findOrFail($id);
        $palette->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
