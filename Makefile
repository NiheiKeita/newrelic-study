# ---------------------------------------------------------------------------
# New Relic 学習用 EC サイト - 開発用コマンド
#   make help でコマンド一覧を表示
# ---------------------------------------------------------------------------
.DEFAULT_GOAL := help

COMPOSE := docker compose
APP     := $(COMPOSE) exec app
# 非対話 (-T) で実行する場合に使う (make init などスクリプト的に使う箇所)
APP_T   := $(COMPOSE) exec -T app

# make fresh / make seed で生成するデータ件数 (例: make fresh PRODUCTS=10000 ORDERS=5000)
PRODUCTS ?= 100
ORDERS   ?= 50

.PHONY: help init env build up stop down restart ps bash logs \
	composer-install key wait-db test-db migrate seed fresh test lint format routes \
	mysql redis check destroy

help: ## コマンド一覧を表示する
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2}'

# ---------------------------------------------------------------------------
# 初回環境構築 (何度実行しても既存の .env / APP_KEY / DB データは壊さない)
# ---------------------------------------------------------------------------
init: env build up composer-install key wait-db test-db migrate seed check ## 初回環境構築 (再実行しても既存データは保持)
	@echo ""
	@echo "環境構築が完了しました: http://localhost:$$(grep -E '^NGINX_PORT=' .env | cut -d= -f2)/api/products"

env: ## .env と api/.env を作成する (既に存在する場合は何もしない)
	@if [ ! -f .env ]; then \
		cp .env.example .env; \
		sed -i.bak \
			-e "s/^USER_ID=.*/USER_ID=$$(id -u)/" \
			-e "s/^GROUP_ID=.*/GROUP_ID=$$(id -g)/" \
			-e "s/^DB_PASSWORD=.*/DB_PASSWORD=$$(openssl rand -hex 16)/" \
			-e "s/^DB_ROOT_PASSWORD=.*/DB_ROOT_PASSWORD=$$(openssl rand -hex 16)/" \
			.env && rm -f .env.bak; \
		echo ".env を作成しました (DB パスワードはランダムに生成)"; \
	else \
		echo ".env は既に存在するためスキップしました"; \
	fi
	@if [ ! -f api/.env ]; then \
		cp api/.env.example api/.env; \
		echo "api/.env を作成しました"; \
	else \
		echo "api/.env は既に存在するためスキップしました"; \
	fi

build: ## Docker イメージをビルドする
	$(COMPOSE) build

up: ## コンテナを起動する (ヘルスチェックが通るまで待つ)
	$(COMPOSE) up -d --wait

stop: ## コンテナを停止する
	$(COMPOSE) stop

down: ## コンテナを削除する (Volume = DB データは削除しない)
	$(COMPOSE) down

restart: ## コンテナを再起動する
	$(COMPOSE) restart
	$(COMPOSE) up -d --wait

ps: ## コンテナの状態を確認する
	$(COMPOSE) ps

bash: ## app コンテナに接続する
	$(APP) bash

logs: ## ログを確認する (例: make logs s=app)
	$(COMPOSE) logs -f --tail=100 $(s)

composer-install: ## Composer の依存関係をインストールする
	$(APP_T) composer install --no-interaction

key: ## APP_KEY が未設定の場合のみ生成する (既存の APP_KEY は上書きしない)
	@if grep -qE '^APP_KEY=.+' api/.env; then \
		echo "APP_KEY は設定済みのためスキップしました"; \
	else \
		$(APP_T) php artisan key:generate --no-interaction; \
	fi

wait-db: ## MySQL が接続を受け付けるまで待つ
	@echo "MySQL の起動を待っています..."
	@for i in $$(seq 1 60); do \
		if $(APP_T) php artisan db:show --no-interaction > /dev/null 2>&1; then \
			echo "MySQL に接続できました"; exit 0; \
		fi; \
		sleep 2; \
	done; \
	echo "MySQL に接続できませんでした (make logs s=db で確認してください)"; exit 1

test-db: ## テスト専用DB (<DB名>_testing) を作成する (既に存在する場合は何もしない)
	@$(COMPOSE) exec -T db sh -c 'mysql -uroot -p"$$MYSQL_ROOT_PASSWORD" 2>/dev/null \
		-e "CREATE DATABASE IF NOT EXISTS \`$${MYSQL_DATABASE}_testing\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; \
		    GRANT ALL PRIVILEGES ON \`$${MYSQL_DATABASE}_testing\`.* TO \`$${MYSQL_USER}\`@\`%\`;" \
		&& echo "テスト用DB $${MYSQL_DATABASE}_testing を準備しました"'

migrate: ## マイグレーションを実行する
	$(APP_T) php artisan migrate --force --no-interaction

seed: ## Seeder を実行する (データが既にあればスキップ)
	$(APP_T) php artisan db:seed --force --no-interaction

fresh: ## 【開発用DBのデータを全削除】テーブルを作り直して Seeder を実行する (例: make fresh PRODUCTS=10000 ORDERS=5000)
	@printf "開発用データベースのデータがすべて削除されます。続行しますか? [y/N] " && read ans && [ "$${ans:-N}" = y ] \
		|| { echo "中止しました"; exit 1; }
	$(COMPOSE) exec -T -e SEED_PRODUCT_COUNT=$(PRODUCTS) -e SEED_ORDER_COUNT=$(ORDERS) app \
		php artisan migrate:fresh --seed --force --no-interaction

test: test-db ## テストを実行する (テスト専用DB newrelic_study_testing を使用)
	$(APP_T) php artisan test

lint: ## コードフォーマットを確認する (Laravel Pint)
	$(APP_T) ./vendor/bin/pint --test

format: ## コードフォーマットを修正する (Laravel Pint)
	$(APP_T) ./vendor/bin/pint

routes: ## API のルーティングを確認する
	$(APP_T) php artisan route:list --except-vendor

mysql: ## MySQL に接続する
	$(COMPOSE) exec db sh -c 'mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"'

redis: ## Redis に接続する
	$(COMPOSE) exec redis redis-cli

check: ## 動作確認 (MySQL / Redis 接続とヘルスチェック)
	$(APP_T) php artisan app:check-connections
	@port=$$(grep -E '^NGINX_PORT=' .env | cut -d= -f2); \
	curl -fsS -o /dev/null -w "GET /up            -> %{http_code}\n" "http://localhost:$${port:-8080}/up" && \
	curl -fsS -o /dev/null -w "GET /api/products  -> %{http_code}\n" "http://localhost:$${port:-8080}/api/products"

destroy: ## 【DB・Redisのデータを全削除】コンテナと Volume を削除する
	@printf "MySQL / Redis の Volume が削除され、データはすべて失われます。続行しますか? [y/N] " && read ans && [ "$${ans:-N}" = y ] \
		|| { echo "中止しました"; exit 1; }
	$(COMPOSE) down --volumes --remove-orphans
