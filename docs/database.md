# データベース設計

EC サイトの最小構成として、4 つのテーブルを作成しています。

- データベース名: `newrelic_study` (テスト用: `newrelic_study_testing`)
- 文字コード: `utf8mb4` / 照合順序: `utf8mb4_0900_ai_ci`
- 金額はすべて **日本円の整数** (`INT UNSIGNED`) で管理しています (小数の誤差を避けるため)

## ER 図

```mermaid
erDiagram
    categories ||--o{ products : contains
    products ||--o{ order_items : included
    orders ||--|{ order_items : contains

    categories {
        bigint id PK
        varchar name UK
        timestamp created_at
        timestamp updated_at
    }

    products {
        bigint id PK
        bigint category_id FK
        varchar name
        text description
        int price
        int stock
        timestamp created_at
        timestamp updated_at
    }

    orders {
        bigint id PK
        varchar status
        int total_price
        timestamp created_at
        timestamp updated_at
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        int quantity
        int unit_price
        timestamp created_at
        timestamp updated_at
    }
```

## テーブル定義

### categories (カテゴリ)

| カラム | 型 | NULL | 説明 |
| --- | --- | --- | --- |
| id | BIGINT UNSIGNED | NO | 主キー |
| name | VARCHAR(100) | NO | カテゴリ名 (**UNIQUE**) |
| created_at | TIMESTAMP | YES | 作成日時 |
| updated_at | TIMESTAMP | YES | 更新日時 |

### products (商品)

| カラム | 型 | NULL | 説明 |
| --- | --- | --- | --- |
| id | BIGINT UNSIGNED | NO | 主キー |
| category_id | BIGINT UNSIGNED | NO | カテゴリ ID (**FK → categories.id**, ON DELETE RESTRICT) |
| name | VARCHAR(255) | NO | 商品名 (INDEX) |
| description | TEXT | NO | 商品説明 |
| price | INT UNSIGNED | NO | 価格 (円) |
| stock | INT UNSIGNED | NO | 在庫数 (既定値 0) |
| created_at | TIMESTAMP | YES | 作成日時 |
| updated_at | TIMESTAMP | YES | 更新日時 |

### orders (注文)

| カラム | 型 | NULL | 説明 |
| --- | --- | --- | --- |
| id | BIGINT UNSIGNED | NO | 主キー |
| status | VARCHAR(20) | NO | 注文ステータス (INDEX)。`pending` (受付済み) / `shipped` (発送済み) / `cancelled` (キャンセル) |
| total_price | INT UNSIGNED | NO | 合計金額 (円)。**サーバー側で計算** |
| created_at | TIMESTAMP | YES | 注文日時 (INDEX) |
| updated_at | TIMESTAMP | YES | 更新日時 |

ステータスの値は `api/app/Enums/OrderStatus.php` (PHP の Backed Enum) で管理しています。
MySQL の `ENUM` 型ではなく `VARCHAR` にしているのは、ステータスを追加するときにテーブル定義の変更が不要になるためです。

### order_items (注文明細)

| カラム | 型 | NULL | 説明 |
| --- | --- | --- | --- |
| id | BIGINT UNSIGNED | NO | 主キー |
| order_id | BIGINT UNSIGNED | NO | 注文 ID (**FK → orders.id**, ON DELETE CASCADE) |
| product_id | BIGINT UNSIGNED | NO | 商品 ID (**FK → products.id**, ON DELETE RESTRICT) |
| quantity | INT UNSIGNED | NO | 数量 |
| unit_price | INT UNSIGNED | NO | 注文時点の単価 (円) |
| created_at | TIMESTAMP | YES | 作成日時 |
| updated_at | TIMESTAMP | YES | 更新日時 |

- `(order_id, product_id)` に **UNIQUE** 制約 (1 つの注文に同じ商品の明細を重複させない)

## テーブル間の関係

| 関係 | 種類 | 説明 |
| --- | --- | --- |
| categories → products | 1 対 多 | 1 つのカテゴリに複数の商品が属する。商品が残っているカテゴリは削除不可 (RESTRICT) |
| orders → order_items | 1 対 多 (1 件以上) | 注文は必ず 1 件以上の明細を持つ。注文を削除すると明細も削除 (CASCADE) |
| products → order_items | 1 対 多 | 1 つの商品が複数の注文明細に含まれる。注文実績のある商品は削除不可 (RESTRICT) |

Eloquent のリレーションは次のとおりです。

```php
Category::products()   // hasMany
Product::category()    // belongsTo
Product::orderItems()  // hasMany
Order::items()         // hasMany
OrderItem::order()     // belongsTo
OrderItem::product()   // belongsTo
```

## テーブルを作成した理由

| テーブル | 理由 |
| --- | --- |
| categories | 商品の絞り込み (検索条件) と、商品一覧で関連データを取得する処理 (Eager Loading / N+1 問題の検証) のため |
| products | EC サイトの中心となるデータ。一覧・検索・ページネーションのパフォーマンス検証や、Redis キャッシュの効果検証に使う |
| orders | 注文の「ヘッダー」。合計金額やステータスを持ち、New Relic で注文件数・売上を可視化 (ビジネス監視) する際の元データになる |
| order_items | 1 回の注文で複数商品を買えるようにするための明細。**注文時点の単価 (`unit_price`)** を保存することで、あとから商品価格が変わっても過去の注文金額が変わらないようにしている |

## インデックス・制約の設計メモ

| 対象 | 種類 | 目的 |
| --- | --- | --- |
| `categories.name` | UNIQUE | 同名カテゴリの重複防止 (Seeder の `firstOrCreate` と組み合わせて重複投入を防ぐ) |
| `products.category_id` | FK (+ INDEX) | カテゴリでの絞り込みを高速化 |
| `products.name` | INDEX | 商品名の前方一致検索・並び替え用。**現在の検索は部分一致 (`LIKE '%キーワード%'`) のためこのインデックスは使われません**。データ件数を増やしたときに New Relic でスロークエリとして観測できる題材として残しています |
| `products.price` / `products.stock` | UNSIGNED | マイナス値を DB レベルで防ぐ (在庫がマイナスになるような更新はエラーになる) |
| `orders.status` / `orders.created_at` | INDEX | ステータスでの絞り込みや新しい順の並び替え用 |
| `order_items (order_id, product_id)` | UNIQUE | 同じ注文内で同一商品の明細が重複しないようにする |

## 在庫の排他制御

注文登録 (`App\Services\OrderService::create`) では、次のように在庫の整合性を保っています。

1. `DB::transaction()` でトランザクションを開始
2. `SELECT ... FOR UPDATE` (`lockForUpdate()`) で注文対象の商品行をロック (デッドロックを避けるため ID 順)
3. 在庫数を確認し、不足していれば例外 → ロールバック
4. 注文・注文明細を作成し、在庫を減らす (`decrement`)
5. コミット (ここでロック解放)

同じ商品に同時に注文が来ても、後から来た処理は 2. で待たされ、先の処理がコミットした後の在庫数で判定されるため、在庫がマイナスになったり売り越したりしません。

> 動作確認: 在庫 10 個の商品に 30 件の注文を同時に送ったところ、成功 10 件 / 在庫不足 (409) 20 件 / 最終在庫 0 になりました。手順は [setup.md](setup.md#同時注文排他制御の確認) を参照してください。

## テストデータ

| データ | 件数 (既定) | 内容 |
| --- | --- | --- |
| categories | 5 | 家電 / ファッション / 食品 / 書籍 / スポーツ・アウトドア |
| products | 100 | 日本語の商品名 (例: 「高性能ワイヤレスイヤホン AB-123」)、価格 300〜50,000 円 |
| orders | 50 | 過去 90 日以内の注文、ステータスはランダム |
| order_items | 注文ごとに 1〜3 件 | 注文時点の商品価格を単価として保存、合計金額と整合 |

- `make seed` を何度実行してもデータは重複しません (カテゴリは `firstOrCreate`、商品・注文は既にデータがあればスキップ)
- 件数を変更する場合: `make fresh PRODUCTS=10000 ORDERS=5000` (⚠️ 既存データは削除されます)
  - 商品は 1,000 件ずつバルクインサートするため、10,000 件でも数秒で生成できます
