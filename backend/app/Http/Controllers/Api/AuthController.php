<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Token login with Laravel Sanctum. The Next.js app keeps the token and sends it as
 * "Authorization: Bearer <token>". Tokens work across domains (e.g. Vercel + a
 * separate API host), which cookie-based SPA auth does not without extra setup.
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        // On a public demo, set REGISTRATION_OPEN=false after creating your own account,
        // so strangers cannot sign up and spend your Gemini quota.
        abort_unless(config('services.registration_open'), 403, 'New sign-ups are closed on this server.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $user = User::create($data);

        return response()->json([
            'data' => ['user' => $user, 'token' => $this->issueToken($user, $request)],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These email and password do not match.']);
        }

        return response()->json([
            'data' => ['user' => $user, 'token' => $this->issueToken($user, $request)],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(null, 204);
    }

    private function issueToken(User $user, Request $request): string
    {
        $device = substr((string) $request->userAgent(), 0, 100) ?: 'web';

        return $user->createToken($device, ['*'], now()->addDays(30))->plainTextToken;
    }
}
