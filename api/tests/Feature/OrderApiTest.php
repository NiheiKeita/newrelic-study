<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // 注文一覧・詳細
    // -----------------------------------------------------------------

    public function test_注文一覧を新しい順に取得できる(): void
    {
        $orders = Order::factory()->count(3)->create();
        OrderItem::factory()->count(2)->for($orders[2])->create();

        $response = $this->getJson('/api/orders');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'status', 'status_label', 'total_price', 'items_count', 'created_at']],
                'meta' => ['current_page', 'total'],
            ])
            ->assertJsonPath('data.0.id', $orders[2]->id)
            ->assertJsonPath('data.0.items_count', 2);
    }

    public function test_注文一覧をページネーションできる(): void
    {
        Order::factory()->count(15)->create();

        $this->getJson('/api/orders?per_page=10&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 15);
    }

    public function test_注文詳細を明細と商品情報付きで取得できる(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Pending, 'total_price' => 2_500]);
        $product = Product::factory()->create(['name' => '国産お米 XY-001']);
        OrderItem::factory()->for($order)->for($product)->create(['quantity' => 2, 'unit_price' => 1_250]);

        $response = $this->getJson("/api/orders/{$order->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', '受付済み')
            ->assertJsonPath('data.total_price', 2_500)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.product.name', '国産お米 XY-001')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', 1_250)
            ->assertJsonPath('data.items.0.subtotal', 2_500);
    }

    public function test_存在しない注文を取得すると404になる(): void
    {
        $this->getJson('/api/orders/999999')->assertNotFound();
    }

    // -----------------------------------------------------------------
    // 注文登録
    // -----------------------------------------------------------------

    public function test_注文を登録できる(): void
    {
        $product = Product::factory()->price(1_000)->stock(10)->create();

        $response = $this->postJson('/api/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_price', 2_000)
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', 1_000);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'status' => 'pending',
            'total_price' => 2_000,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('data.id'),
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 1_000,
        ]);
    }

    public function test_複数の商品を注文できる(): void
    {
        $products = Product::factory()->count(3)->stock(10)->create();

        $response = $this->postJson('/api/orders', [
            'items' => $products->map(fn (Product $product) => [
                'product_id' => $product->id,
                'quantity' => 1,
            ])->all(),
        ]);

        $response->assertCreated()->assertJsonCount(3, 'data.items');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 3);
    }

    public function test_合計金額がサーバー側の商品価格から計算される(): void
    {
        $productA = Product::factory()->price(1_200)->stock(10)->create();
        $productB = Product::factory()->price(350)->stock(10)->create();

        $response = $this->postJson('/api/orders', [
            // クライアントから金額を送っても無視される
            'total_price' => 1,
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 2],
                ['product_id' => $productB->id, 'quantity' => 3],
            ],
        ]);

        // 1,200 × 2 + 350 × 3 = 3,450
        $response->assertCreated()->assertJsonPath('data.total_price', 3_450);
        $this->assertDatabaseHas('orders', ['total_price' => 3_450]);
    }

    public function test_注文すると在庫数が減る(): void
    {
        $productA = Product::factory()->stock(10)->create();
        $productB = Product::factory()->stock(5)->create();

        $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 3],
                ['product_id' => $productB->id, 'quantity' => 5],
            ],
        ])->assertCreated();

        $this->assertSame(7, $productA->fresh()->stock);
        $this->assertSame(0, $productB->fresh()->stock);
    }

    public function test_注文処理の開始と完了がログに出力される(): void
    {
        Log::spy();
        $product = Product::factory()->stock(10)->create();

        $this->postJson('/api/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        Log::shouldHaveReceived('info')->with('注文処理を開始しました', \Mockery::on(
            fn (array $context) => $context['product_ids'] === [$product->id],
        ))->once();
        Log::shouldHaveReceived('info')->with('注文処理が完了しました', \Mockery::on(
            fn (array $context) => isset($context['order_id'], $context['total_price']),
        ))->once();
    }

    // -----------------------------------------------------------------
    // 在庫不足
    // -----------------------------------------------------------------

    public function test_在庫不足の場合は409を返し注文を作成しない(): void
    {
        Log::spy();
        $enough = Product::factory()->stock(10)->create();
        $short = Product::factory()->stock(1)->create();

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $enough->id, 'quantity' => 1],
                ['product_id' => $short->id, 'quantity' => 2],
            ],
        ]);

        $response->assertConflict()
            ->assertJsonPath('shortages.0.product_id', $short->id)
            ->assertJsonPath('shortages.0.requested', 2)
            ->assertJsonPath('shortages.0.available', 1);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame(10, $enough->fresh()->stock);
        $this->assertSame(1, $short->fresh()->stock);

        Log::shouldHaveReceived('warning')->with('在庫不足のため注文できませんでした', \Mockery::type('array'))->once();
    }

    // -----------------------------------------------------------------
    // バリデーション
    // -----------------------------------------------------------------

    public function test_商品が指定されていない場合はバリデーションエラーになる(): void
    {
        $this->postJson('/api/orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->postJson('/api/orders', ['items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_不正な明細はバリデーションエラーになる(): void
    {
        $product = Product::factory()->stock(10)->create();

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => 999999, 'quantity' => 1],         // 存在しない商品
                ['product_id' => $product->id, 'quantity' => 0],   // 数量が 0
                ['product_id' => $product->id, 'quantity' => 'a'], // 数量が数値でない / 商品の重複
                ['quantity' => 1],                                 // 商品IDがない
            ],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'items.0.product_id',
            'items.1.quantity',
            'items.2.quantity',
            'items.2.product_id',
            'items.3.product_id',
        ]);
        $this->assertDatabaseCount('orders', 0);
    }

    // -----------------------------------------------------------------
    // ロールバック
    // -----------------------------------------------------------------

    public function test_注文処理の途中で失敗した場合はすべてロールバックされる(): void
    {
        Log::spy();
        $productA = Product::factory()->stock(10)->create();
        $productB = Product::factory()->stock(10)->create();

        // 2件目の明細を作成するタイミングで擬似的に障害を発生させる
        // (1件目の明細作成・在庫更新が済んだ後に失敗する)
        OrderItem::creating(function (OrderItem $item) use ($productB) {
            if ($item->product_id === $productB->id) {
                throw new RuntimeException('擬似障害');
            }
        });

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 3],
                ['product_id' => $productB->id, 'quantity' => 3],
            ],
        ]);

        $response->assertServerError();

        // 注文・明細は作られず、在庫数も元のまま
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame(10, $productA->fresh()->stock);
        $this->assertSame(10, $productB->fresh()->stock);

        Log::shouldHaveReceived('error')->with('注文処理に失敗しました', \Mockery::on(
            fn (array $context) => $context['exception'] === RuntimeException::class,
        ))->once();
    }
}
