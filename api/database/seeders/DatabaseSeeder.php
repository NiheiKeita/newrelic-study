<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * テストデータの投入
 *
 * - 何度実行しても重複しないよう、各 Seeder は既存データがあればスキップする
 * - 件数を変えて作り直す場合: make fresh PRODUCTS=10000 ORDERS=5000
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            ProductSeeder::class,
            OrderSeeder::class,
        ]);
    }
}
