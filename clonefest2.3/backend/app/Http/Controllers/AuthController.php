<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Register a new user
     */
    public function register(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255|regex:/^[\pL\s\-]+$/u',
                'email' => 'required|string|email|max:255|unique:users',
                'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/',
                'role' => ['sometimes', Rule::in(['admin', 'editor', 'visitor'])],
                'terms_accepted' => 'required|accepted',
            ], [
                'password.regex' => 'Password must contain at least one lowercase letter, one uppercase letter, and one number.',
                'name.regex' => 'Name can only contain letters, spaces, and hyphens.',
            ]);

            // Check if registration is open (could be env setting)
            if (!config('app.registration_open', true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Registration is currently closed'
                ], 403);
            }

            // Default role assignment with restrictions
            $role = 'visitor'; // Default role
            if (isset($validated['role'])) {
                // Only allow admin role assignment by existing admins
                if ($validated['role'] === 'admin') {
                    if (!$request->user() || !$request->user()->isAdmin()) {
                        $role = 'visitor';
                    } else {
                        $role = 'admin';
                    }
                } else {
                    $role = $validated['role'];
                }
            }

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $role,
                'email_verified_at' => null, // Require email verification
            ]);

            // Fire registered event for email verification
            event(new Registered($user));

            $token = $user->createToken('auth_token', ['*'], now()->addDays(30))->plainTextToken;

            Log::info('User registered successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'role' => $user->role
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Registration successful. Please check your email for verification.',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => 30 * 24 * 60 * 60, // 30 days in seconds
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'email_verified' => false,
                        'created_at' => $user->created_at
                    ]
                ]
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Registration failed: ' . $e->getMessage(), [
                'email' => $request->email,
                'request_data' => $request->except(['password', 'password_confirmation'])
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed. Please try again.'
            ], 500);
        }
    }

    /**
     * Login user with rate limiting
     */
    public function login(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => 'required|email',
                'password' => 'required|string',
                'remember' => 'boolean',
                'device_name' => 'nullable|string|max:255'
            ]);

            // Rate limiting
            $key = 'login.' . $request->ip();
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $seconds = RateLimiter::availableIn($key);
                return response()->json([
                    'status' => 'error',
                    'message' => "Too many login attempts. Please try again in {$seconds} seconds.",
                    'retry_after' => $seconds
                ], 429);
            }

            $user = User::where('email', $validated['email'])->first();

            if (!$user || !Hash::check($validated['password'], $user->password)) {
                RateLimiter::hit($key, 300); // 5 minute penalty

                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid credentials'
                ], 401);
            }

            // Check if user account is active
            if ($user->status === 'suspended') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Account suspended. Please contact support.'
                ], 403);
            }

            // Clear rate limiting on successful login
            RateLimiter::clear($key);

            // Create token with appropriate expiration
            $tokenExpiry = $validated['remember'] ?? false ? now()->addDays(30) : now()->addHours(8);
            $deviceName = $validated['device_name'] ?? 'Unknown Device';

            $token = $user->createToken($deviceName, ['*'], $tokenExpiry)->plainTextToken;

            // Update login timestamp
            $user->update(['last_login_at' => now()]);

            Log::info('User logged in successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent()
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Login successful',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => $tokenExpiry->diffInSeconds(now()),
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                        'email_verified' => $user->email_verified_at !== null,
                        'last_login_at' => $user->last_login_at
                    ]
                ]
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Login failed: ' . $e->getMessage(), [
                'email' => $request->email,
                'ip' => $request->ip()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Login failed. Please try again.'
            ], 500);
        }
    }

    /**
     * Get current user profile with additional data
     */
    public function profile(Request $request)
    {
        try {
            $user = $request->user();

            // Load additional profile data
            $user->load(['images' => function($query) {
                $query->select('id', 'uploaded_by', 'created_at')
                     ->latest()
                     ->limit(5);
            }]);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'email_verified' => $user->email_verified_at !== null,
                    'created_at' => $user->created_at,
                    'last_login_at' => $user->last_login_at,
                    'images_count' => $user->images()->count(),
                    'albums_count' => $user->albums()->count(),
                    'statistics' => [
                        'total_images' => $user->images()->count(),
                        'recent_images' => $user->images,
                        'total_albums' => $user->albums()->count(),
                    ],
                    'permissions' => [
                        'can_upload' => $user->canUpload(),
                        'can_moderate' => $user->canModerate(),
                        'can_admin' => $user->isAdmin(),
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Profile fetch failed: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to fetch profile'
            ], 500);
        }
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request)
    {
        try {
            $user = $request->user();

            $validated = $request->validate([
                'name' => 'sometimes|string|max:255|regex:/^[\pL\s\-]+$/u',
                'email' => 'sometimes|string|email|max:255|unique:users,email,' . $user->id,
                'current_password' => 'required_with:password|string',
                'password' => 'sometimes|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/',
            ]);

            // Verify current password if trying to change password
            if (isset($validated['password'])) {
                if (!Hash::check($validated['current_password'], $user->password)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Current password is incorrect'
                    ], 400);
                }
                $validated['password'] = Hash::make($validated['password']);
            }

            // Remove current_password from update data
            unset($validated['current_password']);

            $user->update($validated);

            Log::info('User profile updated', [
                'user_id' => $user->id,
                'updated_fields' => array_keys($validated)
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ]
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Profile update failed: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Profile update failed'
            ], 500);
        }
    }

    /**
     * Logout user (revoke current token)
     */
    public function logout(Request $request)
    {
        try {
            $user = $request->user();

            // Revoke current token
            $request->user()->currentAccessToken()->delete();

            Log::info('User logged out', [
                'user_id' => $user->id,
                'email' => $user->email
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Logged out successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Logout failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Logout failed'
            ], 500);
        }
    }

    /**
     * Logout from all devices (revoke all tokens)
     */
    public function logoutAll(Request $request)
    {
        try {
            $user = $request->user();

            // Revoke all tokens
            $user->tokens()->delete();

            Log::info('User logged out from all devices', [
                'user_id' => $user->id,
                'email' => $user->email
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Logged out from all devices successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Logout all failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Logout failed'
            ], 500);
        }
    }

    /**
     * Send password reset link
     */
    public function forgotPassword(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => 'required|email|exists:users,email'
            ]);

            $status = Password::sendResetLink($validated);

            if ($status === Password::RESET_LINK_SENT) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Password reset link sent to your email'
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send password reset link'
            ], 400);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Password reset request failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send password reset link'
            ], 500);
        }
    }

    /**
     * Reset password with token
     */
    public function resetPassword(Request $request)
    {
        try {
            $validated = $request->validate([
                'token' => 'required|string',
                'email' => 'required|email',
                'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/',
            ]);

            $status = Password::reset(
                $validated,
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password)
                    ])->setRememberToken(Str::random(60));

                    $user->save();

                    event(new PasswordReset($user));
                }
            );

            if ($status === Password::PASSWORD_RESET) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Password reset successfully'
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Password reset failed. Invalid or expired token.'
            ], 400);

        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Password reset failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Password reset failed'
            ], 500);
        }
    }
}
