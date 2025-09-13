<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\View;
use Illuminate\Validation\Rule;

class ViewController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json(View::with(['image','user'])->paginate(20));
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
        $view = View::create($validated);
        return response()->json($view, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $view = View::with(['image','user'])->findOrFail($id);
        return response()->json($view);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $view = View::findOrFail($id);
        $validated = $request->validate([
            'image_id' => 'sometimes|integer|exists:images,id',
            'user_id' => 'sometimes|integer|exists:users,id',
        ]);
        $view->update($validated);
        return response()->json($view);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $view = View::findOrFail($id);
        $view->delete();
        return response()->json(['message' => 'Deleted']);
    }
}
