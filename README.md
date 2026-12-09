# newrelic-study

New Relic のさまざまな機能を実際に試しながら学ぶための、**シンプルな EC サイトの API** です。
Docker Compose で起動でき、`make init` を 1 回実行するだけで環境構築が完了します。

今回は Laravel API と Docker 環境までを実装しています。
今後、Go の API・React のフロントエンド・New Relic の計装を段階的に追加していく予定です。

- 商品一覧 / 商品詳細 / カテゴリ一覧 API
- 注文登録 / 注文一覧 / 注文詳細 API (DB トランザクション + 行ロックによる在庫の排他制御)
- 日本語のテストデータ (件数を変えて 10,000 件以上も生成可能)
- 自動テスト (テスト専用 DB を使うので開発データは消えない)

## 目次

- [使用技術とバージョン](#使用技術とバージョン)
- [ディレクトリ構成](#ディレクトリ構成)
- [システム構成図](#システム構成図)
- [必要な開発環境](#必要な開発環境)
- [初回環境構築](#初回環境構築)
- [Makefile のコマンド一覧](#makefile-のコマンド一覧)
- [API 一覧](#api-一覧)
- [API の実行例](#api-の実行例)
- [テスト](#テスト)
- [今後の実装予定](#今後の実装予定)

詳細なドキュメントは `docs/` にあります。

| ドキュメント | 内容 |
| --- | --- |
| [docs/setup.md](docs/setup.md) | 詳細な環境構築手順・Dockerfile / Compose の説明・トラブルシューティング |
| [docs/architecture.md](docs/architecture.md) | システム構成・リクエストの処理経路・今後の構成 |
| [docs/database.md](docs/database.md) | テーブル定義・ER 図 |

## 使用技術とバージョン

2026 年 12 月時点の最新安定版を採用しています (RC / Beta などのプレリリース版は使用していません)。
Docker イメージはすべてバージョンを明示し、`latest` タグには依存していません。

| 技術 | バージョン | Docker イメージ / 備考 |
| --- | --- | --- |
| PHP (PHP-FPM) | **8.5.13** | `php:8.5.13-fpm-trixie` ※下記参照 |
| Laravel | **13.46.0** | `laravel/framework` (スケルトンは `laravel/laravel` 13.x) |
| Composer | **2.11.3** | `composer:2.11.3` からバイナリをコピー |
| Nginx | **1.30.8** (stable) | `nginx:1.30.8-alpine` |
| MySQL | **9.7.4** (LTS) | `mysql:9.7.4` |
| Redis | **8.12.2** | `redis:8.12.2-alpine` |
| phpredis (PHP 拡張) | **6.3.0** | PECL の最新 stable |
| PHPUnit | 12.5.48 | Laravel 標準のテスト機能 |
| Laravel Pint | 1.32.3 | コードフォーマッター |
| Docker Compose | v2 系 | `compose.yaml` (Compose Specification) |

### バージョンを選んだ理由

| 技術 | 理由 |
| --- | --- |
| PHP 8.5 | 2026 年 11 月に **PHP 8.6.0** がリリースされていますが、**New Relic PHP Agent は 2026 年 12 月時点で PHP 8.6 に未対応** です (公式の互換性表は 8.5 まで。8.5 は Agent v12.4.0.29 以降で対応)。今後 New Relic を導入するため、Agent が公式サポートしている最新版の **PHP 8.5** を採用しました。Agent が 8.6 に対応した時点で `infra/docker/php/Dockerfile` の `FROM` を変更すればアップグレードできます。 |
| Debian (trixie) ベースの PHP イメージ | New Relic PHP Agent は glibc 版の利用が一般的で、導入手順もシンプルなため Alpine (musl) ではなく Debian ベースにしています。 |
| Laravel 13 | 最新メジャーバージョン。PHP 8.3〜8.5 をサポートしており、New Relic PHP Agent も Laravel を自動計装の対象としています。 |
| Nginx 1.30 | 偶数系の **stable** ブランチの最新版です (奇数系 1.31 は mainline)。 |
| MySQL 9.7 | **最新の LTS** です。MySQL 26.x 系 (カレンダーバージョニング) は Innovation リリースのため採用していません。 |
| Redis 8.12 | 最新安定版です。 |
| phpredis 6.3.0 | 6.4.0 は RC 版のため、最新の stable を採用しています。 |

## ディレクトリ構成

```text
newrelic-study/
├── api/                      # Laravel API (独立したアプリケーション)
│   ├── app/
│   │   ├── Enums/            # 注文ステータス
│   │   ├── Exceptions/       # 在庫不足などのドメイン例外
│   │   ├── Http/
│   │   │   ├── Controllers/Api/
│   │   │   ├── Middleware/   # リクエストID付与 など
│   │   │   ├── Requests/     # FormRequest (バリデーション)
│   │   │   └── Resources/    # API Resource (レスポンス整形)
│   │   ├── Listeners/        # ヘルスチェック時の MySQL / Redis 疎通確認
│   │   ├── Models/
│   │   └── Services/         # ビジネスロジック (注文処理など)
│   ├── config/seeding.php    # テストデータ件数の設定
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── routes/api.php
│   └── tests/Feature/
├── service/                  # Go API (後日実装)
├── front/                    # React + TypeScript (後日実装)
├── infra/
│   └── docker/
│       ├── php/
│       │   ├── Dockerfile
│       │   ├── php.ini
│       │   └── www.conf      # PHP-FPM プール設定
│       ├── nginx/
│       │   └── default.conf
│       └── mysql/
│           └── my.cnf
├── docs/
│   ├── architecture.md
│   ├── database.md
│   └── setup.md
├── compose.yaml
├── Makefile
├── .env.example              # Docker Compose 用 (ポート・DB 接続情報)
├── .gitignore
└── README.md
```

## システム構成図

### 今回構築した構成

```mermaid
flowchart TD
    Client[ブラウザ / curl]

    subgraph Docker Compose
        Nginx[Nginx]
        App[PHP-FPM / Laravel]
        MySQL[(MySQL)]
        Redis[(Redis)]

        Nginx -->|FastCGI| App
        App --> MySQL
        App --> Redis
    end

    Client -->|"HTTP (localhost:8080)"| Nginx
```

### 最終的な構成 (予定)

```mermaid
flowchart TD
    User[ユーザー] --> React[React]

    subgraph Docker Compose
        React -->|HTTP| Nginx[Nginx]
        Nginx -->|FastCGI| Laravel[PHP-FPM / Laravel]
        Laravel --> MySQL[(MySQL)]
        Laravel --> Redis[(Redis)]
        Laravel -->|HTTP| Go[Go API]
    end
```

## 必要な開発環境

| ツール | 備考 |
| --- | --- |
| Docker Desktop (または Docker Engine + Compose v2) | Apple Silicon / Intel Mac の両方で動作確認済みの構成 (`linux/amd64` は強制していません) |
| make | macOS には標準で入っています |
| git | |
| curl | API の動作確認に使用 |
| openssl | `make init` で DB パスワードをランダム生成するのに使用 (macOS 標準) |

PHP や Composer、MySQL をホストにインストールする必要はありません。

## 初回環境構築

```bash
git clone https://github.com/NiheiKeita/newrelic-study.git
cd newrelic-study
make init
```

`make init` では次の処理を順番に行います。

1. `.env` / `api/.env` の作成 (既に存在する場合はスキップ。DB パスワードはランダム生成)
2. Docker イメージのビルド
3. コンテナの起動 (ヘルスチェックが通るまで待機)
4. Composer 依存関係のインストール
5. `APP_KEY` の生成 (未設定の場合のみ)
6. データベースの起動待ち
7. テスト用データベースの作成 (存在しない場合のみ)
8. マイグレーション
9. Seeder の実行 (データが既にある場合はスキップ)
10. 動作確認 (MySQL / Redis 接続、`/up`、`/api/products`)

完了すると http://localhost:8080/api/products にアクセスできます。

> `make init` は何度実行しても、既存の `.env`・`APP_KEY`・データベースのデータを上書き・削除しません。

ポート 8080 が使用中の場合は、`.env` の `NGINX_PORT` を変更して `make up` してください。

## Makefile のコマンド一覧

`make help` で一覧を表示できます。

| コマンド | 内容 |
| --- | --- |
| `make help` | コマンド一覧 |
| `make init` | 初回環境構築 (再実行しても既存データは保持) |
| `make up` | コンテナ起動 |
| `make build` | Docker イメージのビルド |
| `make stop` | コンテナ停止 |
| `make down` | コンテナ削除 (**Volume は削除しない** のでデータは残る) |
| `make restart` | コンテナ再起動 |
| `make ps` | コンテナの状態確認 |
| `make bash` | app コンテナに接続 |
| `make logs` | ログ確認 (`make logs s=app` でサービス指定) |
| `make composer-install` | Composer 依存関係のインストール |
| `make migrate` | マイグレーション |
| `make seed` | Seeder 実行 (データが既にあればスキップ) |
| `make fresh` | ⚠️ **開発用 DB のデータを全削除** して作り直す (確認あり)。`make fresh PRODUCTS=10000 ORDERS=5000` で件数指定 |
| `make test` | テスト実行 (テスト専用 DB を使用) |
| `make lint` | コードフォーマット確認 (Laravel Pint) |
| `make format` | コードフォーマット修正 (Laravel Pint) |
| `make routes` | API ルーティング確認 |
| `make mysql` | MySQL へ接続 |
| `make redis` | Redis へ接続 |
| `make check` | MySQL / Redis の接続確認とヘルスチェック |
| `make destroy` | ⚠️ **MySQL / Redis の Volume ごと全削除** (確認あり) |

## API 一覧

| メソッド | URL | 内容 |
| --- | --- | --- |
| GET | `/up` | ヘルスチェック (MySQL / Redis への接続も確認) |
| GET | `/api/categories` | カテゴリ一覧 |
| GET | `/api/products` | 商品一覧 |
| GET | `/api/products/{product}` | 商品詳細 |
| GET | `/api/orders` | 注文一覧 |
| GET | `/api/orders/{order}` | 注文詳細 |
| POST | `/api/orders` | 注文登録 |

### 商品一覧のクエリパラメーター

| パラメーター | 内容 | 例 |
| --- | --- | --- |
| `category_id` | カテゴリで絞り込み | `category_id=1` |
| `keyword` | 商品名の部分一致検索 | `keyword=イヤホン` |
| `per_page` | 1 ページあたりの件数 (1〜100、既定値 20) | `per_page=10` |
| `page` | ページ番号 | `page=2` |

### 主なレスポンスステータス

| ステータス | 発生条件 |
| --- | --- |
| 200 OK | 取得成功 |
| 201 Created | 注文登録成功 |
| 404 Not Found | 商品・注文が存在しない |
| 409 Conflict | 在庫不足 (注文は作成されない) |
| 422 Unprocessable Entity | バリデーションエラー |

## API の実行例

```bash
# ヘルスチェック
curl -i http://localhost:8080/up

# カテゴリ一覧
curl -s http://localhost:8080/api/categories

# 商品一覧 (カテゴリ 1 の中から「イヤホン」を検索、1ページ5件)
curl -s -G http://localhost:8080/api/products \
  -d category_id=1 --data-urlencode keyword=イヤホン -d per_page=5

# 商品詳細
curl -s http://localhost:8080/api/products/1

# 注文登録 (金額は送らない。サーバー側で計算される)
curl -s -X POST http://localhost:8080/api/orders \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  -d '{"items":[{"product_id":1,"quantity":2},{"product_id":2,"quantity":1}]}'

# 注文一覧 / 注文詳細
curl -s http://localhost:8080/api/orders
curl -s http://localhost:8080/api/orders/1
```

<details>
<summary>注文登録のレスポンス例 (201 Created)</summary>

```json
{
  "data": {
    "id": 51,
    "status": "pending",
    "status_label": "受付済み",
    "total_price": 15100,
    "items": [
      {
        "id": 94,
        "product_id": 1,
        "product": {
          "id": 1,
          "name": "丈夫な料理本 MF-471",
          "description": "丈夫な料理本 MF-471です。毎日の暮らしを快適にします。",
          "price": 4700,
          "stock": 86,
          "category": { "id": 1, "name": "家電" },
          "created_at": "2026-12-09T22:10:53+09:00",
          "updated_at": "2026-12-09T22:11:29+09:00"
        },
        "quantity": 1,
        "unit_price": 4700,
        "subtotal": 4700
      }
    ],
    "created_at": "2026-12-09T22:11:29+09:00",
    "updated_at": "2026-12-09T22:11:29+09:00"
  }
}
```

</details>

<details>
<summary>在庫不足のレスポンス例 (409 Conflict)</summary>

```json
{
  "message": "在庫が不足している商品があります。",
  "errors": {
    "items": ["商品ID 3 の在庫が不足しています (注文数: 100, 在庫数: 95)"]
  },
  "shortages": [
    { "product_id": 3, "requested": 100, "available": 95 }
  ]
}
```

</details>

すべてのレスポンスには `X-Request-Id` ヘッダーが付与され、同じ ID がログにも出力されます。

## テスト

```bash
make test
```

- Laravel 標準のテスト機能 (PHPUnit) を使用しています。
- テストは開発用 DB (`newrelic_study`) とは別の **`newrelic_study_testing`** で実行されるため、開発データは消えません。
  (`api/phpunit.xml` で DB 名を上書きし、さらに `api/tests/TestCase.php` で DB 名が `_testing` で終わらない場合はテストを中断します)

| テストファイル | 内容 |
| --- | --- |
| `HealthCheckTest` | ヘルスチェック、リクエスト ID |
| `CategoryApiTest` | カテゴリ一覧 |
| `ProductApiTest` | 商品一覧・詳細・存在しない商品・検索・カテゴリ絞り込み・ページネーション・N+1 が起きないこと |
| `OrderApiTest` | 注文一覧・詳細・登録・複数商品・合計金額・在庫更新・在庫不足・バリデーション・ロールバック・ログ出力 |
| `SeederTest` | 初期データ件数、複数回実行しても重複しないこと、件数指定 |

コードフォーマットは `make lint` で確認、`make format` で修正できます。

## 今後の実装予定

| 予定 | 内容 |
| --- | --- |
| New Relic APM | PHP Agent を app コンテナに導入し、Laravel API のパフォーマンスを計測 |
| N+1 問題の検証 | `ProductService` の `with('category')` を外した場合との比較 |
| キャッシュの検証 | 商品一覧を Redis にキャッシュする前後の比較 |
| Go API | `service/` に実装し、Laravel から HTTP で呼び出して Distributed Tracing を検証 |
| React フロントエンド | `front/` に React + TypeScript + Vite で実装し、Browser Monitoring を検証 |
| Logs in Context | Laravel / Go のログを New Relic に送信 |
| Infrastructure / DB Monitoring | コンテナの CPU・メモリ、MySQL の状態を監視 |
| Dashboards / Alerts / Service Levels / NRQL | 注文件数や売上の可視化、API の成功率・応答時間の監視 |

対象外: スマホアプリ (Flutter / Mobile Monitoring)、認証、決済。
