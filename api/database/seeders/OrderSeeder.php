<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        if (Order::query()->exists()) {
            $this->command?->warn('注文データが既に存在するためスキップしました (作り直す場合は make fresh)');

            return;
        }

        $count = (int) config('seeding.orders');

        // [id => price] の形で商品価格を取得しておく
        $prices = Product::query()->pluck('price', 'id');

        if ($prices->isEmpty()) {
            $this->command?->warn('商品が存在しないため注文は作成しませんでした');

            return;
        }

        DB::transaction(function () use ($count, $prices) {
            for ($i = 0; $i < $count; $i++) {
                // 1〜3種類の商品をランダムに選ぶ
                $productIds = $prices->keys()->random(min(fake()->numberBetween(1, 3), $prices->count()));

                $items = collect($productIds)->map(fn (int $productId) => [
                    'product_id' => $productId,
                    'quantity' => fake()->numberBetween(1, 3),
                    'unit_price' => $prices[$productId],
                ]);

                $createdAt = fake()->dateTimeBetween('-90 days');

                $order = Order::factory()->create([
                    'status' => fake()->randomElement(OrderStatus::cases()),
                    'total_price' => $items->sum(fn (array $item) => $item['unit_price'] * $item['quantity']),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                $order->items()->createMany($items->all());
            }
        });

        $this->command?->info("注文を {$count} 件作成しました");
    }
}
