<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_カテゴリ一覧を取得できる(): void
    {
        $categories = Category::factory()->count(3)->create();

        $response = $this->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'name']]])
            ->assertJsonPath('data.0.id', $categories[0]->id)
            ->assertJsonPath('data.0.name', $categories[0]->name);
    }
}
