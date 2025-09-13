<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserController extends Controller
{
    // List all users
    public function index()
    {
        return JsonResource::collection(User::all());
    }

    // Show a single user
    public function show($id)
    {
        $user = User::findOrFail($id);
        return new JsonResource($user);
    }
}
