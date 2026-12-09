<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_初期データが作成される(): void
    {
        $this->seed();

        $this->assertSame(5, Category::count());
        $this->assertSame(100, Product::count());
        $this->assertSame(50, Order::count());

        // 注文の合計金額が明細と一致している
        Order::with('items')->get()->each(fn (Order $order) => $this->assertSame(
            $order->items->sum(fn ($item) => $item->unit_price * $item->quantity),
            $order->total_price,
        ));
    }

    public function test_複数回実行してもデータが重複しない(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(5, Category::count());
        $this->assertSame(100, Product::count());
        $this->assertSame(50, Order::count());
    }

    public function test_件数を指定してデータを生成できる(): void
    {
        config(['seeding.products' => 1_500, 'seeding.orders' => 10]);

        $this->seed();

        $this->assertSame(1_500, Product::count());
        $this->assertSame(10, Order::count());
    }
}
