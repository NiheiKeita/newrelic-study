<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /** 一度に INSERT する件数 (大量データ生成時のメモリ・クエリ数を抑える) */
    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        if (Product::query()->exists()) {
            $this->command?->warn('商品データが既に存在するためスキップしました (作り直す場合は make fresh)');

            return;
        }

        $count = (int) config('seeding.products');
        $categoryIds = Category::query()->pluck('id')->all();

        for ($created = 0; $created < $count; $created += self::CHUNK_SIZE) {
            $size = min(self::CHUNK_SIZE, $count - $created);
            $now = now();

            // Factory で属性だけ作り (raw)、バルクインサートで高速に登録する
            // category_id を指定しないと Factory がカテゴリを新規作成してしまうため、既存カテゴリから選ぶ
            $rows = Product::factory()
                ->count($size)
                ->raw(fn () => [
                    'category_id' => fake()->randomElement($categoryIds),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            Product::query()->insert($rows);
        }

        $this->command?->info("商品を {$count} 件作成しました");
    }
}
