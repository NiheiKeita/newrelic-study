<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * 日本語の商品名を作るための単語リスト
     * (Faker の ja_JP ロケールには商品名が無いため自前で用意している)
     */
    private const ADJECTIVES = [
        '高性能', 'コンパクト', 'プレミアム', '軽量', 'スタンダード', '大容量',
        '国産', 'オーガニック', '限定', 'しっとり', 'ふわふわ', '丈夫な',
    ];

    private const NOUNS = [
        'ワイヤレスイヤホン', 'ノートパソコン', '電気ケトル', 'ドライヤー', 'ロボット掃除機',
        'Tシャツ', 'デニムパンツ', 'スニーカー', 'レザー財布', 'ニット帽',
        'コーヒー豆', '緑茶', 'チョコレート', 'オリーブオイル', 'お米',
        '技術書', '料理本', '絵本', '旅行ガイド', '写真集',
        'ヨガマット', 'ランニングシューズ', 'テント', '水筒', 'ダンベル',
    ];

    private const FEATURES = [
        '毎日の暮らしを快適にします。',
        'ギフトにもおすすめです。',
        '長く使える品質にこだわりました。',
        '人気の定番アイテムです。',
        '初めての方にも使いやすい設計です。',
    ];

    public function definition(): array
    {
        $name = fake()->randomElement(self::ADJECTIVES)
            .fake()->randomElement(self::NOUNS)
            .' '.strtoupper(fake()->bothify('??-###'));

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'description' => $name.'です。'.fake()->randomElement(self::FEATURES),
            // 100円単位の価格 (300円〜50,000円)
            'price' => fake()->numberBetween(3, 500) * 100,
            'stock' => fake()->numberBetween(0, 200),
        ];
    }

    /**
     * 在庫数を指定する
     */
    public function stock(int $stock): static
    {
        return $this->state(fn () => ['stock' => $stock]);
    }

    /**
     * 価格を指定する
     */
    public function price(int $price): static
    {
        return $this->state(fn () => ['price' => $price]);
    }
}
