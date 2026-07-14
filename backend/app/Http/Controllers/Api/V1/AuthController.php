<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $roleName = RoleName::from($request->string('role')->toString());
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        $user = DB::transaction(function () use ($request, $role): User {
            $user = User::query()->create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->lower()->toString(),
                'password' => $request->string('password')->toString(),
                'role_id' => $role->id,
            ]);

            $acceptedAt = now();
            $user->policyAcceptances()->createMany([
                [
                    'policy' => 'terms',
                    'version' => $request->string('terms_version')->toString(),
                    'accepted_at' => $acceptedAt,
                ],
                [
                    'policy' => 'privacy',
                    'version' => $request->string('privacy_version')->toString(),
                    'accepted_at' => $acceptedAt,
                ],
            ]);

            return $user;
        });

        event(new Registered($user));

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('role')),
                'token' => $this->issueToken($user, $request),
            ],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()
            ->with('role')
            ->where('email', $request->string('email')->lower()->toString())
            ->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if ($user->suspended_at !== null) {
            return response()->json([
                'message' => 'This account is suspended.',
                'code' => 'account_suspended',
            ], 423);
        }

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $this->issueToken($user, $request),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'user' => new UserResource($request->user()->load('role')),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Signed out successfully.',
        ]);
    }

    public function revokeAllTokens(Request $request): JsonResponse
    {
        $revokedTokens = $request->user()->tokens()->delete();

        return response()->json([
            'data' => [
                'revoked_tokens' => $revokedTokens,
            ],
            'message' => 'Signed out from all devices successfully.',
        ]);
    }

    private function deviceName(Request $request): string
    {
        return $request->string('device_name', 'web')->toString();
    }

    private function issueToken(User $user, Request $request): string
    {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration'));

        return $user->createToken(
            $this->deviceName($request),
            ['*'],
            $expiresAt,
        )->plainTextToken;
    }
}
