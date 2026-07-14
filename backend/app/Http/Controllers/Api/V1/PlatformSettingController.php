<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformSettingController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PlatformSettings $settings,
    ) {}

    public function publicIndex(): JsonResponse
    {
        return response()->json(['data' => PlatformSetting::query()
            ->where('is_public', true)
            ->orderBy('key')
            ->pluck('value', 'key')]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => PlatformSetting::query()
            ->orderBy('key')
            ->get()
            ->map(fn (PlatformSetting $setting): array => [
                'key' => $setting->key,
                'value' => $setting->value,
                'is_public' => $setting->is_public,
                'updated_at' => $setting->updated_at?->toIso8601String(),
            ])]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $specification = config("platform.settings.{$key}");
        abort_unless(is_array($specification), 404, 'Unknown platform setting.');
        $validated = $request->validate(['value' => $specification['rules']]);
        $admin = $this->user($request);

        $setting = DB::transaction(function () use ($key, $validated, $specification, $admin): PlatformSetting {
            $setting = PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $validated['value'],
                    'is_public' => (bool) ($specification['public'] ?? false),
                    'updated_by' => $admin->id,
                ],
            );
            $this->auditLogger->record(
                $admin,
                'platform_setting.updated',
                $setting,
                ['key' => $key],
            );

            return $setting;
        });
        $this->settings->forget($key);

        return response()->json(['data' => [
            'key' => $setting->key,
            'value' => $setting->value,
            'is_public' => $setting->is_public,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }
}
