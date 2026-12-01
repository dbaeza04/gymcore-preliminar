<?php
namespace Tests\Feature;

use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    public function test_health_endpoint_returns_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('name', 'GymCore API')
            ->assertJsonPath('status', 'ok');
    }

    public function test_user_profile_requires_a_sanctum_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }
}
