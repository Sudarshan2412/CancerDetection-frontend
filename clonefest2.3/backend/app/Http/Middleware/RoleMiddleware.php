<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $role
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if (!$request->user()) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $user = $request->user();

        // Check if user has required role or higher
        $roles = ['visitor', 'editor', 'admin'];
        $userRoleIndex = array_search($user->role, $roles);
        $requiredRoleIndex = array_search($role, $roles);

        if ($userRoleIndex === false || $userRoleIndex < $requiredRoleIndex) {
            return response()->json(['message' => 'Forbidden - insufficient permissions'], 403);
        }

        return $next($request);
    }
}
