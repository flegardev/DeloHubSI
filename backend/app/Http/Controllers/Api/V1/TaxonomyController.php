<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Http\Resources\Api\V1\LocationResource;
use App\Http\Resources\Api\V1\SkillResource;
use App\Models\Category;
use App\Models\Location;
use App\Models\Skill;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class TaxonomyController extends Controller
{
    private const CACHE_TTL_SECONDS = 21_600;

    public function categories(): JsonResponse
    {
        return $this->cached('taxonomies:categories:v1', fn (): array => Category::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => (new CategoryResource($category))->resolve())
            ->all());
    }

    public function locations(): JsonResponse
    {
        return $this->cached('taxonomies:locations:v1', fn (): array => Location::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Location $location): array => (new LocationResource($location))->resolve())
            ->all());
    }

    public function skills(): JsonResponse
    {
        return $this->cached('taxonomies:skills:v1', fn (): array => Skill::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Skill $skill): array => (new SkillResource($skill))->resolve())
            ->all());
    }

    /** @param Closure(): list<array<string, mixed>> $resolver */
    private function cached(string $key, Closure $resolver): JsonResponse
    {
        return response()->json([
            'data' => Cache::remember($key, self::CACHE_TTL_SECONDS, $resolver),
        ]);
    }
}
