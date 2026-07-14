<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

class PlatformSettings
{
    public function get(string $key): mixed
    {
        $specification = config("platform.settings.{$key}");

        if (! is_array($specification)) {
            return null;
        }

        return Cache::remember("platform-setting:{$key}", now()->addMinutes(10), fn (): mixed => PlatformSetting::query()->whereKey($key)->value('value') ?? ($specification['default'] ?? null));
    }

    public function integer(string $key): int
    {
        return (int) $this->get($key);
    }

    public function forget(string $key): void
    {
        Cache::forget("platform-setting:{$key}");
    }
}
