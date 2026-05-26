<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiRootTest extends TestCase
{
    public function test_api_root_returns_service_information(): void
    {
        $this->getJson('/api/v1')
            ->assertOk()
            ->assertJsonPath('name', 'Peace Elite Trading API')
            ->assertJsonPath('version', 'v1')
            ->assertJsonStructure([
                'name',
                'version',
                'documentation',
                'endpoints' => [
                    'auth',
                    'listings',
                    'orders',
                    'admin',
                ],
            ]);
    }
}
