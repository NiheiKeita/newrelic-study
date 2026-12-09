# システム構成

## 概要

New Relic の学習用に、EC サイトを想定した API を Docker Compose 上で動かしています。
リポジトリはモノレポ構成ですが、Laravel (`api/`)・Go (`service/`)・React (`front/`) はそれぞれ **独立したアプリケーション** として管理します (依存関係ファイルや設定は各ディレクトリ内で完結させます)。

## 現在の構成

```mermaid
flowchart TD
    Client[ブラウザ / curl]

    subgraph Docker Compose
        Nginx["nginx<br/>Nginx 1.30"]
        App["app<br/>PHP-FPM 8.5 / Laravel 13"]
        MySQL[("db<br/>MySQL 9.7 LTS")]
        Redis[("redis<br/>Redis 8.12")]

        Nginx -->|"FastCGI (app:9000)"| App
        App -->|"TCP (db:3306)"| MySQL
        App -->|"TCP (redis:6379)"| Redis
    end

    Client -->|"HTTP 127.0.0.1:8080"| Nginx
```

## コンテナの役割

| サービス | イメージ | 役割 | ホストへの公開 | 永続化 |
| --- | --- | --- | --- | --- |
| `nginx` | `nginx:1.30.8-alpine` | Web サーバー。静的ファイルを返し、それ以外は PHP-FPM に FastCGI で渡す | `127.0.0.1:${NGINX_PORT:-8080}` のみ | なし |
| `app` | `infra/docker/php/Dockerfile` (`php:8.5.13-fpm-trixie`) | Laravel を実行する PHP-FPM。Composer もこのコンテナで実行 | なし | `./api` をバインドマウント |
| `db` | `mysql:9.7.4` | アプリケーションのデータを保存 | なし | Volume `db-data` |
| `redis` | `redis:8.12.2-alpine` | キャッシュ (今回は接続確認のみ。今後キャッシュの比較検証に使用) | なし | Volume `redis-data` (AOF 有効) |

### 設計上のポイント

- **コンテナ間はサービス名で通信** します (`app:9000`, `db:3306`, `redis:6379`)。`container_name` は指定していません。
- **ホストに公開するのは Nginx だけ** で、`127.0.0.1` にバインドしているため同じネットワーク上の他の端末からはアクセスできません。MySQL / Redis には `make mysql` / `make redis` (コンテナ内のクライアント) で接続します。
- **起動順序とヘルスチェック**: `app` は `db` と `redis` が healthy になってから、`nginx` は `app` が healthy になってから起動します。

| サービス | ヘルスチェック |
| --- | --- |
| nginx | `GET /nginx-health` (Nginx 自身が 200 を返す) |
| app | PHP-FPM の `ping.path` に FastCGI で問い合わせて `pong` が返るか (`cgi-fcgi`) |
| db | `mysqladmin ping -h 127.0.0.1` (TCP で確認) |
| redis | `redis-cli ping` |

- アプリとしてのヘルスチェックは Laravel 標準の `GET /up` です。`DiagnosingHealth` イベントのリスナー (`app/Listeners/CheckDependenciesHealth.php`) で **MySQL と Redis への接続も確認** しており、どちらかに接続できない場合は 500 を返します。将来 New Relic Synthetic Monitoring で監視する対象を想定しています。

## リクエストの処理経路

`GET /api/products?category_id=1` を例にした処理の流れです。

```mermaid
sequenceDiagram
    autonumber
    participant C as Client
    participant N as Nginx
    participant F as PHP-FPM
    participant L as Laravel
    participant DB as MySQL

    C->>N: GET /api/products?category_id=1
    Note over N: try_files で実ファイルが無いため<br/>/index.php に内部リダイレクト
    N->>F: FastCGI (SCRIPT_FILENAME=/var/www/html/public/index.php)
    F->>L: public/index.php
    Note over L: Middleware<br/>AssignRequestId (X-Request-Id 付与)
    Note over L: Router → ProductController@index
    Note over L: ProductIndexRequest でバリデーション
    L->>DB: select count(*) from products where category_id = 1
    L->>DB: select * from products where category_id = 1 limit 20
    L->>DB: select * from categories where id in (...)  ← Eager Loading
    Note over L: ProductResource で JSON に整形
    L-->>F: JSON レスポンス
    F-->>N: FastCGI レスポンス
    N-->>C: 200 OK (X-Request-Id ヘッダー付き)
```

### Laravel 内のレイヤー

| レイヤー | 配置 | 責務 |
| --- | --- | --- |
| Middleware | `app/Http/Middleware` | リクエスト ID の付与 (ログに自動で付く)、JSON の日本語をエスケープしない |
| FormRequest | `app/Http/Requests` | 入力値のバリデーション (金額などクライアントから受け取らない値はルールに含めない) |
| Controller | `app/Http/Controllers/Api` | リクエストを受け取り、Service を呼び、Resource で返すだけ |
| Service | `app/Services` | ビジネスロジック (検索条件の組み立て、注文処理・在庫の排他制御・ログ出力) |
| Model | `app/Models` | Eloquent モデルとリレーション |
| Resource | `app/Http/Resources` | レスポンスの JSON 形式を定義 |
| Exception | `app/Exceptions` | 在庫不足 (`InsufficientStockException` → 409) |

Repository パターンは、今回は Eloquent をそのまま使えば十分なため導入していません。
カテゴリ一覧のように処理が単純なものは、Service を作らず Controller から直接 Eloquent を使っています。

### 注文登録の処理

```mermaid
sequenceDiagram
    autonumber
    participant C as Client
    participant Ctl as OrderController
    participant S as OrderService
    participant DB as MySQL

    C->>Ctl: POST /api/orders {"items": [...]}
    Note over Ctl: StoreOrderRequest でバリデーション<br/>(失敗時は 422)
    Ctl->>S: create(items)
    Note over S: Log: 注文処理を開始しました
    S->>DB: BEGIN
    S->>DB: SELECT ... FROM products WHERE id IN (...) ORDER BY id FOR UPDATE
    alt 在庫不足
        Note over S: Log(warning): 在庫不足
        S->>DB: ROLLBACK
        S-->>C: 409 Conflict
    else 在庫あり
        S->>DB: INSERT INTO orders (合計金額はサーバーで計算)
        loop 商品ごと
            S->>DB: INSERT INTO order_items (注文時点の単価)
            S->>DB: UPDATE products SET stock = stock - ?
        end
        S->>DB: COMMIT
        Note over S: Log: 注文処理が完了しました
        S-->>Ctl: Order
        Ctl-->>C: 201 Created
    end
    Note over S: 想定外の例外 → ROLLBACK<br/>Log(error): 注文処理に失敗しました → 500
```

## ログ

Laravel 標準のログ機能 (Monolog) を使用しています。

- 出力先: `api/storage/logs/laravel.log` と stderr (`make logs s=app` で確認可能)
- リクエストごとに `request_id` / `method` / `path` を `Context` に追加しているため、すべてのログに自動で付与されます
- パスワードなどの機密情報は出力していません (注文処理のログには商品 ID・数量・金額のみ)

```text
[2026-12-09 22:11:47] local.INFO: 注文処理を開始しました {"product_ids":[5],"item_count":1,"total_quantity":1} {"request_id":"dd8bcb01-...","method":"POST","path":"api/orders"}
[2026-12-09 22:11:47] local.WARNING: 在庫不足のため注文できませんでした {"shortages":[{"product_id":5,"requested":1,"available":0}]} {"request_id":"dd8bcb01-...","method":"POST","path":"api/orders"}
```

| ログ | レベル | 出力箇所 |
| --- | --- | --- |
| 注文処理の開始 | info | `OrderService::create` |
| 注文処理の完了 | info | `OrderService::create` (order_id, total_price を含む) |
| 在庫不足 | warning | `OrderService::ensureStockIsAvailable` |
| 注文処理の失敗 | error | `OrderService::create` (例外クラス・メッセージを含む) |
| 想定外の例外 | error | Laravel の例外ハンドラーが自動で出力 (request_id 付き) |

## 今後 Go や React を追加した場合の構成

```mermaid
flowchart TD
    User[ユーザー]

    subgraph Docker Compose
        Front["front<br/>React + TypeScript + Vite"]
        Nginx[nginx]
        App["app<br/>PHP-FPM / Laravel"]
        Go["service<br/>Go API"]
        MySQL[(db)]
        Redis[(redis)]
        NRInfra["newrelic-infra<br/>(Infrastructure Agent)"]
    end

    NR[(New Relic)]

    User -->|HTTP| Front
    Front -->|"HTTP /api/*"| Nginx
    Nginx -->|FastCGI| App
    App --> MySQL
    App --> Redis
    App -->|"HTTP (traceparent ヘッダー)"| Go

    App -. APM / Logs .-> NR
    Go -. APM / Logs .-> NR
    Front -. Browser .-> NR
    NRInfra -. Infrastructure / MySQL .-> NR
```

追加時の方針は次のとおりです。

| 追加するもの | 方針 |
| --- | --- |
| Go API (`service/`) | `compose.yaml` に `service` サービスを追加。Laravel からは `http://service:8080` のようにサービス名で呼び出す。ホストには公開しない |
| React (`front/`) | 開発時は Vite の dev server を `front` サービスとして追加し、`127.0.0.1:5173` のみ公開。API は Nginx 経由で呼び出す |
| New Relic PHP Agent | `infra/docker/php/Dockerfile` に Agent のインストールを追加し、ライセンスキーは `.env` の環境変数で渡す (Git 管理しない) |
| New Relic Infrastructure Agent | 公式イメージを `compose.yaml` に追加し、MySQL インテグレーションを設定 |
| Distributed Tracing | Laravel → Go の HTTP 呼び出しを、New Relic の PHP Agent と Go Agent で計装して W3C Trace Context で連携させる |
