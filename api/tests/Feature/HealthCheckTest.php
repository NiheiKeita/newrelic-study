<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_ヘルスチェックが200を返す(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_レスポンスにリクエスト識別子のヘッダーが付与される(): void
    {
        $response = $this->getJson('/api/categories');

        $response->assertOk()->assertHeader('X-Request-Id');
    }
}
