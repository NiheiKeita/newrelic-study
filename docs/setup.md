# 環境構築手順

## 前提条件

| ツール | 確認コマンド |
| --- | --- |
| Docker Desktop (Compose v2 を含む) | `docker compose version` |
| make | `make --version` |
| git | `git --version` |
| curl | `curl --version` |
| openssl | `openssl version` (`.env` の DB パスワード生成に使用) |

Apple Silicon (arm64) と Intel Mac (amd64) のどちらでも動作します。
使用している公式イメージはどれもマルチアーキテクチャ対応のため、`platform: linux/amd64` は指定していません。

## 1. リポジトリを取得する

```bash
git clone https://github.com/NiheiKeita/newrelic-study.git
cd newrelic-study
```

## 2. make init を実行する

```bash
make init
```

内部では次のコマンドが順番に実行されます (それぞれ個別に実行することもできます)。

| 順番 | ターゲット | 処理内容 | 再実行時の動き |
| --- | --- | --- | --- |
| 1 | `make env` | `.env.example` → `.env`、`api/.env.example` → `api/.env` をコピー。`.env` の `USER_ID` / `GROUP_ID` をホストのユーザーに合わせ、DB パスワードをランダム生成 | ファイルがあればスキップ |
| 2 | `make build` | app コンテナのイメージをビルド | キャッシュが効くので高速 |
| 3 | `make up` | `docker compose up -d --wait` (全コンテナが healthy になるまで待つ) | 起動済みなら何もしない |
| 4 | `make composer-install` | `composer install` (composer.lock の通りにインストール) | 差分がなければ何もしない |
| 5 | `make key` | `php artisan key:generate` | **`APP_KEY` が設定済みならスキップ** (上書きしない) |
| 6 | `make wait-db` | Laravel から MySQL に接続できるまで最大 120 秒待つ | |
| 7 | `make test-db` | テスト用 DB `newrelic_study_testing` を作成し権限を付与 | `IF NOT EXISTS` なので何もしない |
| 8 | `make migrate` | マイグレーション | 未実行のものだけ実行 |
| 9 | `make seed` | テストデータ投入 | **データがあればスキップ** (重複しない) |
| 10 | `make check` | MySQL / Redis の接続確認と `/up`, `/api/products` へのリクエスト | |

成功すると最後に次のように表示されます。

```text
MySQL : OK (version 9.7.4, database newrelic_study)
Redis : OK (version 8.12.2, connection-check=2026-12-09T22:10:53+09:00)
GET /up            -> 200
GET /api/products  -> 200

環境構築が完了しました: http://localhost:8080/api/products
```

## 3. 環境変数の管理

環境変数ファイルは 2 つあり、どちらも **Git 管理しません** (`.env.example` のみコミットしています)。

| ファイル | 用途 | 主な項目 |
| --- | --- | --- |
| `.env` (リポジトリ直下) | Docker Compose 用 | `NGINX_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `USER_ID`, `GROUP_ID` |
| `api/.env` | Laravel 用 | `APP_KEY`, `APP_ENV`, `LOG_*`, `CACHE_STORE`, `SEED_*_COUNT` |

DB の接続情報は `.env` だけで管理し、`compose.yaml` の `environment` で `db` コンテナ (MySQL の初期ユーザー作成) と `app` コンテナ (Laravel の `DB_*`) の両方に渡しています。
同じパスワードを 2 か所に書かなくて済むため、設定のズレが起きません。

## Dockerfile の説明

`infra/docker/php/Dockerfile` の要点です。

```dockerfile
FROM php:8.5.13-fpm-trixie
COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer
```

- 公式の PHP-FPM イメージ (Debian trixie ベース) を使用しています。New Relic PHP Agent の導入を見据えて glibc 系を選んでいます。
- Composer は公式 Composer イメージからバイナリだけをコピーする「マルチステージ COPY」で導入しています。

```dockerfile
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev libfcgi-bin default-mysql-client \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis
```

| 拡張機能 | 用途 |
| --- | --- |
| pdo_mysql | MySQL への接続 |
| redis (phpredis) | Redis への接続 (PECL) |
| bcmath / intl | Laravel の数値・多言語処理 |
| zip | Composer のパッケージ展開 |
| pcntl | Artisan コマンドのシグナル処理 |
| opcache | **PHP 8.5 から本体に組み込み** のためインストール不要。`php.ini` で有効化 |

```dockerfile
ARG USER_ID=1000
ARG GROUP_ID=1000
RUN ... useradd --uid "${USER_ID}" --gid "${GROUP_ID}" ... app
USER app
```

- **権限問題の対策**: ホストと同じ UID/GID の一般ユーザー `app` で PHP-FPM を実行します。バインドマウントした `api/storage` や `api/bootstrap/cache`、`api/vendor` の所有者がホストのユーザーと一致するため、`chmod 777` などの過剰な権限設定が不要になります (`USER_ID` / `GROUP_ID` は `make init` が `.env` に自動設定)。
- root 以外で起動した PHP-FPM はワーカーも同じユーザーで動くため、`www.conf` では `user` / `group` を指定していません。

その他の設定ファイル:

| ファイル | 内容 |
| --- | --- |
| `infra/docker/php/php.ini` | タイムゾーン、エラーをログ (stderr) に出力、OPcache の有効化 (開発用に `validate_timestamps=1` / `revalidate_freq=0` でソース変更を即時反映) |
| `infra/docker/php/www.conf` | ポート 9000 で待ち受け、ヘルスチェック用 `ping.path`、Laravel の stderr ログを `docker logs` に流す `catch_workers_output`、コンテナの環境変数をワーカーに渡す `clear_env = no` |
| `infra/docker/nginx/default.conf` | Document Root は `public`、`try_files` で Laravel のルーティングへ、`.env` などドットファイルへのアクセスを 404、`index.php` 以外の PHP は実行しない |
| `infra/docker/mysql/my.cnf` | `utf8mb4`、タイムゾーン、スロークエリログ |

## Docker Compose の説明

`compose.yaml` の要点です。

```yaml
services:
  app:
    build:
      context: ./infra/docker/php
      args:
        USER_ID: ${USER_ID:-1000}
        GROUP_ID: ${GROUP_ID:-1000}
    volumes:
      - ./api:/var/www/html          # ソース変更は再ビルド不要で即時反映
    environment:
      DB_HOST: db                    # サービス名で接続
      DB_PASSWORD: ${DB_PASSWORD:?DB_PASSWORD を .env に設定してください}
      REDIS_HOST: redis
    depends_on:
      db:    { condition: service_healthy }
      redis: { condition: service_healthy }

  nginx:
    image: nginx:1.30.8-alpine
    ports:
      - "127.0.0.1:${NGINX_PORT:-8080}:80"   # localhost のみに公開、ポートは .env で変更可能
    volumes:
      - ./api/public:/var/www/html/public:ro  # 静的ファイル配信に必要な public だけ

  db:
    image: mysql:9.7.4
    volumes:
      - db-data:/var/lib/mysql       # 名前付き Volume で永続化
    healthcheck:
      test: ["CMD-SHELL", "mysqladmin ping -h 127.0.0.1 ..."]

  redis:
    image: redis:8.12.2-alpine
    command: ["redis-server", "--appendonly", "yes"]
    volumes:
      - redis-data:/data
```

- `${DB_PASSWORD:?...}` は、値が未設定のときにエラーで止めるための書き方です。
- MySQL のヘルスチェックで `-h 127.0.0.1` を指定しているのは、初回起動時の初期化中に立ち上がる **一時サーバーが TCP 接続を受け付けない** ためです。ソケット経由で ping すると初期化完了前に healthy と判定されてしまいます。
- `make down` は `docker compose down` (Volume は残る)、Volume まで削除するのは `make destroy` だけです。

## Laravel の設定

Laravel 13 のスケルトン (`laravel/laravel`) から、API 専用アプリとして次の変更を行っています。

| 変更 | 内容 |
| --- | --- |
| API ルートの追加 | `routes/api.php` を作成し `bootstrap/app.php` の `withRouting(api: ...)` で登録 (`php artisan install:api` は Sanctum を追加するため使っていません) |
| 不要ファイルの削除 | フロントエンド資材 (Vite / CSS / JS / welcome ビュー)、users・cache・jobs のマイグレーション、User モデル |
| DB | MySQL (接続情報は compose から環境変数で注入) |
| セッション | `SESSION_DRIVER=array` (API のみのため保存しない) |
| キャッシュ | `CACHE_STORE=redis` |
| ログ | `LOG_STACK=single,stderr` (ファイルと `docker compose logs` の両方) |
| ロケール | `APP_LOCALE=ja`、`APP_FAKER_LOCALE=ja_JP`、`APP_TIMEZONE=Asia/Tokyo`、`lang/ja/validation.php` (使用ルールのみ) |
| ミドルウェア | `AssignRequestId` (`X-Request-Id` とログへの `request_id` 付与)、`UnescapedUnicodeJson` (JSON の日本語をエスケープしない) |
| ヘルスチェック | `/up` 実行時に MySQL / Redis への接続を確認 (`app/Listeners/CheckDependenciesHealth.php`) |

### テスト用データベースの分離

テストは `RefreshDatabase` でテーブルを作り直すため、開発用 DB で実行するとデータが消えてしまいます。そこで次の 3 段構えにしています。

1. `make test-db` でテスト専用 DB `newrelic_study_testing` を作成
2. `api/phpunit.xml` で `DB_DATABASE` を `newrelic_study_testing` に **強制上書き**
3. `api/tests/TestCase.php` で接続先 DB 名が `_testing` で終わらなければテストを中断

> **ハマりポイント**: compose の `environment` で渡した環境変数は PHP の `$_SERVER` に入り、Laravel は `$_ENV` より `$_SERVER` を優先して読みます。そのため `phpunit.xml` の `<env name="DB_DATABASE" ... force="true"/>` だけでは上書きできず、**`<server name="DB_DATABASE" ... force="true"/>` も必要** です。実際に構築中この問題に遭遇し、3. の安全装置がテストを止めたことで開発データの削除を防げました。

## MySQL の接続確認

```bash
# Laravel から確認
docker compose exec app php artisan db:show

# MySQL クライアントで接続 (パスワードはコンテナの環境変数から渡される)
make mysql
```

```sql
mysql> SHOW TABLES;
mysql> SELECT COUNT(*) FROM products;
mysql> SHOW VARIABLES LIKE 'character_set_server';   -- utf8mb4
```

## Redis の接続確認

```bash
# Laravel から確認 (キーの書き込み・読み込みとバージョン表示)
docker compose exec app php artisan app:check-connections

# redis-cli で接続
make redis
```

```text
127.0.0.1:6379> PING
PONG
127.0.0.1:6379> KEYS *
1) "newrelic_study_database_connection-check"
```

## API の動作確認

```bash
curl -i http://localhost:8080/up
curl -s http://localhost:8080/api/categories
curl -s "http://localhost:8080/api/products?per_page=5&page=2"
curl -s -G http://localhost:8080/api/products --data-urlencode keyword=イヤホン
curl -s http://localhost:8080/api/products/1
curl -s http://localhost:8080/api/orders
curl -s http://localhost:8080/api/orders/1

# 注文登録
curl -s -X POST http://localhost:8080/api/orders \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"product_id":1,"quantity":2},{"product_id":2,"quantity":1}]}'

# 在庫不足 (409)
curl -s -X POST http://localhost:8080/api/orders \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"product_id":1,"quantity":100000}]}'

# バリデーションエラー (422)
curl -s -X POST http://localhost:8080/api/orders \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"product_id":"x","quantity":0}]}'

# .env にはアクセスできない (404)
curl -i http://localhost:8080/.env
```

`jq` が入っていれば `| jq` で整形すると見やすくなります。

### 同時注文（排他制御）の確認

在庫 10 個の商品に 30 件の注文を同時に送り、売り越しが起きないことを確認します。

```bash
# 商品 5 の在庫を 10 にする
docker compose exec app php artisan tinker --execute 'App\Models\Product::whereKey(5)->update(["stock" => 10]);'

# 30 並列で 1 個ずつ注文
seq 1 30 | xargs -P 30 -I{} curl -s -o /dev/null -w '%{http_code}\n' \
  -X POST http://localhost:8080/api/orders \
  -H 'Content-Type: application/json' \
  -d '{"items":[{"product_id":5,"quantity":1}]}' | sort | uniq -c
#   10 201
#   20 409

curl -s http://localhost:8080/api/products/5   # "stock": 0
```

### 大量データでの確認

```bash
# ⚠️ 開発用 DB のデータは削除されます
make fresh PRODUCTS=10000 ORDERS=5000

# 元の件数 (商品 100 / 注文 50) に戻す
make fresh
```

## ログの確認

```bash
make logs s=app                     # stderr に出力されたログ
tail -f api/storage/logs/laravel.log
```

## トラブルシューティング

| 症状 | 原因と対処 |
| --- | --- |
| `Bind for 127.0.0.1:8080 failed: port is already allocated` | 8080 番ポートを別のプロセスが使用しています。`.env` の `NGINX_PORT` を `8090` などに変更して `make up` |
| `DB_PASSWORD を .env に設定してください` | `.env` がありません。`make env` (または `make init`) を実行 |
| `make init` が `MySQL に接続できませんでした` で止まる | `make logs s=db` でエラーを確認。初回起動は初期化に 30 秒ほどかかります。パスワードを変更した場合は下記参照 |
| `Access denied for user 'newrelic'` (SQLSTATE 1045) / `.env` の DB パスワードを変えたら接続できない | MySQL のユーザーは **Volume が空の初回起動時にだけ** 作成されます。`.env` を削除して `make init` し直した (= パスワードが再生成された) 場合も、古い Volume のパスワードと食い違って発生します。データを消してよければ `make destroy` → `make init` |
| `Permission denied` (storage / vendor) | `.env` の `USER_ID` / `GROUP_ID` がホストの `id -u` / `id -g` と一致しているか確認し、`make build && make up` |
| テスト実行時に「テスト用ではない DB に接続しようとした」と出る | `api/phpunit.xml` の `DB_DATABASE` 上書き設定を確認 (`<server>` と `<env>` の両方が必要) |
| `Unknown database 'newrelic_study_testing'` | `make test-db` を実行 (`make test` でも自動実行されます) |
| コードを変更したのに反映されない | OPcache は毎リクエストでタイムスタンプを確認する設定です。`config:cache` / `route:cache` を実行した場合は `docker compose exec app php artisan optimize:clear` |
| Apple Silicon で `no matching manifest` | 使用イメージはすべて arm64 対応です。独自にイメージを追加した場合はそのイメージの対応アーキテクチャを確認してください |

## 環境の削除

```bash
make down      # コンテナとネットワークを削除 (データは残る)
make destroy   # ⚠️ Volume も削除 (MySQL / Redis のデータがすべて消える)
```
