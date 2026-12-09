# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Laravel (PHP-FPM) 用イメージ
#
# - PHP は New Relic PHP Agent が公式サポートしている最新版 (8.5) を使用
#   (PHP 8.6 は 2026-12 時点で Agent 未対応のため採用しない。README 参照)
# - glibc 系 (Debian trixie) ベース: 将来 New Relic Agent を導入しやすいため
# ---------------------------------------------------------------------------
FROM php:8.5.13-fpm-trixie

# Composer は公式イメージからバイナリだけをコピーする
COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer

# ---------------------------------------------------------------------------
# OS パッケージ & PHP 拡張機能
# - pdo_mysql : MySQL 接続
# - bcmath    : 金額計算などの任意精度演算
# - intl      : Laravel の Number / 多言語処理
# - zip       : Composer がパッケージ展開に使用
# - pcntl     : Artisan コマンドのシグナル処理
# - redis     : phpredis (PECL)
# - opcache   : PHP 8.5 から本体に組み込み済み (php.ini で有効化)
# - libfcgi-bin: PHP-FPM のヘルスチェック (cgi-fcgi コマンド) 用
# ---------------------------------------------------------------------------
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libicu-dev \
        libfcgi-bin \
        default-mysql-client \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY www.conf /usr/local/etc/php-fpm.d/zz-www.conf

# ---------------------------------------------------------------------------
# ホストと同じ UID/GID の一般ユーザーで実行する
# - バインドマウントした api/ 配下 (storage, bootstrap/cache, vendor) を
#   ホストとコンテナの両方から同じ所有者で読み書きでき、777 等が不要になる
# ---------------------------------------------------------------------------
ARG USER_ID=1000
ARG GROUP_ID=1000
RUN (getent group "${GROUP_ID}" || groupadd --gid "${GROUP_ID}" app) \
    && useradd --uid "${USER_ID}" --gid "${GROUP_ID}" --create-home --shell /bin/bash app \
    && mkdir -p /var/www/html \
    && chown app:"${GROUP_ID}" /var/www/html

WORKDIR /var/www/html
USER app

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=5 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1

CMD ["php-fpm"]
