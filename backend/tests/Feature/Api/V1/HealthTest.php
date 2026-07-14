<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_backend_root_identifies_the_api(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertJsonPath('data.api', '/api/v1');
    }

    public function test_health_endpoint_is_available(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.service', config('app.name'));
    }
}
