<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_商品一覧をカテゴリ情報付きで取得できる(): void
    {
        $category = Category::factory()->create(['name' => '家電']);
        Product::factory()->count(3)->for($category)->create();

        $response = $this->getJson('/api/products');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'description', 'price', 'stock', 'category' => ['id', 'name']]],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('data.0.category.name', '家電');
    }

    public function test_商品一覧はカテゴリを一括取得するためクエリ数が商品数に比例しない(): void
    {
        Product::factory()->count(10)->create(); // カテゴリも10件作られる

        DB::enableQueryLog();
        $this->getJson('/api/products')->assertOk();
        $queries = DB::getQueryLog();

        // count / products / categories の 3 クエリ (N+1 なら 1 + 1 + 10 クエリになる)
        $this->assertCount(3, $queries);
    }

    public function test_商品一覧をページネーションできる(): void
    {
        Product::factory()->count(25)->create();

        $response = $this->getJson('/api/products?per_page=10&page=3');

        $response->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 3);
    }

    public function test_1ページあたりの件数の上限を超えるとバリデーションエラーになる(): void
    {
        $this->getJson('/api/products?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_商品名で検索できる(): void
    {
        Product::factory()->create(['name' => '高性能ワイヤレスイヤホン']);
        Product::factory()->create(['name' => 'コンパクトワイヤレスイヤホン']);
        Product::factory()->create(['name' => 'オーガニック緑茶']);

        $response = $this->getJson('/api/products?keyword='.urlencode('イヤホン'));

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_検索キーワードのワイルドカード文字はエスケープされる(): void
    {
        Product::factory()->create(['name' => '100%オレンジジュース']);
        Product::factory()->create(['name' => 'りんごジュース']);

        $this->getJson('/api/products?keyword='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', '100%オレンジジュース');
    }

    public function test_カテゴリで絞り込みできる(): void
    {
        $food = Category::factory()->create(['name' => '食品']);
        $book = Category::factory()->create(['name' => '書籍']);
        Product::factory()->count(2)->for($food)->create();
        Product::factory()->count(4)->for($book)->create();

        $response = $this->getJson("/api/products?category_id={$book->id}");

        $response->assertOk()->assertJsonCount(4, 'data');
        collect($response->json('data'))->each(
            fn (array $product) => $this->assertSame($book->id, $product['category']['id']),
        );
    }

    public function test_存在しないカテゴリで絞り込むとバリデーションエラーになる(): void
    {
        $this->getJson('/api/products?category_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
    }

    public function test_商品詳細を取得できる(): void
    {
        $product = Product::factory()->create([
            'name' => '技術書 AB-123',
            'price' => 3_300,
            'stock' => 12,
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', '技術書 AB-123')
            ->assertJsonPath('data.price', 3_300)
            ->assertJsonPath('data.stock', 12)
            ->assertJsonPath('data.category.id', $product->category_id);
    }

    public function test_存在しない商品を取得すると404になる(): void
    {
        $this->getJson('/api/products/999999')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
