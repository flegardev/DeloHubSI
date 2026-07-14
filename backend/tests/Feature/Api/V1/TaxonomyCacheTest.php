<?php

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TaxonomyCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);
        Cache::flush();
    }

    public function test_public_taxonomies_are_cached_as_versioned_primitive_payloads(): void
    {
        $first = $this->getJson('/api/v1/categories')
            ->assertOk()
            ->json('data');

        Category::query()->create([
            'name' => 'Začasna kategorija',
            'slug' => 'zacasna-kategorija',
        ]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertExactJson(['data' => $first]);

        Cache::forget('taxonomies:categories:v1');

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'zacasna-kategorija']);
    }
}
