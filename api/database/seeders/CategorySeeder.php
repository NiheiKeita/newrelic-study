<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public const NAMES = ['家電', 'ファッション', '食品', '書籍', 'スポーツ・アウトドア'];

    public function run(): void
    {
        // firstOrCreate なので、何度実行しても同じカテゴリは1件しか作られない
        foreach (self::NAMES as $name) {
            Category::firstOrCreate(['name' => $name]);
        }
    }
}
