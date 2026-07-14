<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SuspendUserRequest;
use App\Http\Resources\Api\V1\AdminUserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::enum(RoleName::class)],
            'suspended' => ['nullable', 'boolean'],
        ]);
        $query = User::query()->with('role')->latest();

        if (isset($validated['search'])) {
            $search = trim((string) $validated['search']);
            $query->where(fn ($users) => $users
                ->whereLike('name', "%{$search}%", caseSensitive: false)
                ->orWhereLike('email', "%{$search}%", caseSensitive: false));
        }

        if (isset($validated['role'])) {
            $query->whereHas('role', fn ($role) => $role->where('name', $validated['role']));
        }

        if (array_key_exists('suspended', $validated)) {
            $validated['suspended'] ? $query->whereNotNull('suspended_at') : $query->whereNull('suspended_at');
        }

        return AdminUserResource::collection($query->paginate(30)->withQueryString());
    }

    public function suspend(SuspendUserRequest $request, User $user): AdminUserResource
    {
        $admin = $this->admin($request);

        if ($user->hasRole(RoleName::Admin) || $user->id === $admin->id) {
            throw ValidationException::withMessages([
                'user' => ['Administrator accounts cannot be suspended through this endpoint.'],
            ]);
        }

        DB::transaction(function () use ($user, $admin, $request): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->forceFill([
                'suspended_at' => $locked->suspended_at ?? now(),
                'suspension_reason' => $request->validated('reason'),
                'suspended_by' => $admin->id,
            ])->save();
            $locked->tokens()->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            $this->auditLogger->record(
                $admin,
                'user.suspended',
                $locked,
                ['reason' => $request->validated('reason')],
            );
        });

        return new AdminUserResource($user->refresh()->load('role'));
    }

    public function restore(Request $request, User $user): AdminUserResource
    {
        $admin = $this->admin($request);

        DB::transaction(function () use ($user, $admin): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->forceFill([
                'suspended_at' => null,
                'suspension_reason' => null,
                'suspended_by' => null,
            ])->save();
            $this->auditLogger->record($admin, 'user.suspension_lifted', $locked);
        });

        return new AdminUserResource($user->refresh()->load('role'));
    }

    private function admin(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
