<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Location;
use App\Models\Skill;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminTaxonomyController extends Controller
{
    /** @var array<string, class-string<Model>> */
    private const TYPES = [
        'categories' => Category::class,
        'locations' => Location::class,
        'skills' => Skill::class,
    ];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function store(Request $request, string $type): JsonResponse
    {
        $modelClass = $this->modelClass($type);
        $table = (new $modelClass)->getTable();
        $validated = $request->validate($this->rules($type, $table));
        $validated['slug'] = Str::slug((string) ($validated['slug'] ?? $validated['name']));
        $admin = $this->user($request);

        $model = DB::transaction(function () use ($modelClass, $validated, $admin, $type): Model {
            $model = $modelClass::query()->create($validated);
            $this->auditLogger->record($admin, 'taxonomy.created', $model, ['type' => $type]);

            return $model;
        });
        $this->forgetPublicCache($type);

        return response()->json(['data' => $model], 201);
    }

    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $modelClass = $this->modelClass($type);
        $model = $modelClass::query()->findOrFail($id);
        $table = $model->getTable();
        $validated = $request->validate($this->rules($type, $table, $model->getKey(), true));

        if (array_key_exists('slug', $validated)) {
            $validated['slug'] = Str::slug((string) $validated['slug']);
        }

        $admin = $this->user($request);
        DB::transaction(function () use ($model, $validated, $admin, $type): void {
            $model->fill($validated)->save();
            $this->auditLogger->record($admin, 'taxonomy.updated', $model, ['type' => $type]);
        });
        $this->forgetPublicCache($type);

        return response()->json(['data' => $model->refresh()]);
    }

    /** @return array<string, mixed> */
    private function rules(string $type, string $table, mixed $ignore = null, bool $partial = false): array
    {
        $presence = $partial ? 'sometimes' : 'required';
        $rules = [
            'name' => [$presence, 'string', 'min:2', 'max:120', Rule::unique($table, 'name')->ignore($ignore)],
            'slug' => [$partial ? 'sometimes' : 'nullable', 'string', 'min:2', 'max:140', Rule::unique($table, 'slug')->ignore($ignore)],
        ];

        if ($type === 'locations') {
            $rules['region'] = [$partial ? 'sometimes' : 'nullable', 'nullable', 'string', 'max:120'];
        }

        return $rules;
    }

    /** @return class-string<Model> */
    private function modelClass(string $type): string
    {
        abort_unless(isset(self::TYPES[$type]), 404, 'Unknown taxonomy type.');

        return self::TYPES[$type];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'Unauthenticated.');

        return $user;
    }

    private function forgetPublicCache(string $type): void
    {
        Cache::forget("taxonomies:{$type}:v1");
    }
}
