# syntax=docker/dockerfile:1

# FinanceMaster arka ucu: FrankenPHP (Caddy + PHP). Aynı imaj üç rolde çalışır:
#   app       → HTTP (API + ön yüze vekil), açılışta göç
#   worker    → php artisan queue:work
#   scheduler → php artisan schedule:work (yedek dâhil)

# Özetle sabitlenir: aynı etiket sonradan başka imaja taşınsa da derleme değişmez.
# Dependabot (docker) özeti günceller.
ARG PHP_IMAGE=dunglas/frankenphp:1-php8.4-alpine@sha256:ea2f9583764127c80e7d1889cacc8ac88a7b112fd237d71cb1270ede51b285c4

# ---------------------------------------------------------------- bağımlılıklar
FROM ${PHP_IMAGE} AS base

RUN set -eux; \
    install-php-extensions pdo_mysql intl zip opcache pcntl bcmath; \
    # Yedekleme: mysqldump/mysql istemcisi, MySQL 8 kimlik doğrulama eklentisi
    # (caching_sha2_password, mariadb-connector-c içinde) ve GNU tar.
    # libcap: FrankenPHP'nin ek yetkisini kaldırmak için.
    apk add --no-cache mariadb-client mariadb-connector-c tar libcap

COPY docker/app/php.ini $PHP_INI_DIR/conf.d/zz-financemaster.ini

WORKDIR /app

# ---------------------------------------------------------------- composer
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
# Önce yalnızca bağımlılıklar: kaynak değiştiğinde bu katman önbellekten gelir.
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

COPY . .
RUN set -eux; \
    mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    # package:discover burada çalışır; paket önbelleği (yalnızca üretim
    # paketleri) imaja girer.
    composer dump-autoload --no-dev --optimize --no-interaction

# ---------------------------------------------------------------- çalışma imajı
FROM base AS runtime

ARG UID=1000
ARG GID=1000

COPY --from=vendor /app /app
COPY docker/app/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/app/entrypoint.sh /usr/local/bin/financemaster-entrypoint

RUN set -eux; \
    addgroup -g "${GID}" app; \
    adduser -D -u "${UID}" -G app -h /app -s /sbin/nologin app; \
    # Yalnızca yazılması gereken yerler kullanıcıya ait; kod salt okunur kalır.
    rm -rf storage; \
    mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
             storage/framework/sessions storage/framework/views storage/logs \
             bootstrap/cache /var/backups/financemaster /config/caddy /data/caddy; \
    ln -s ../storage/app/public public/storage; \
    chown -R app:app storage bootstrap/cache /var/backups/financemaster /config/caddy /data/caddy; \
    chmod 700 /var/backups/financemaster; \
    # Kök olmayan kullanıcı 1024 altı bağlantı noktası açmayacağı için ek yetki gerekmez.
    setcap -r /usr/local/bin/frankenphp || true

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    BACKUP_PATH=/var/backups/financemaster \
    BACKUP_DUMP_BINARY=mariadb-dump \
    BACKUP_CLIENT_BINARY=mariadb \
    SERVER_NAME=:8080

USER app
EXPOSE 8080

HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=4 \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["financemaster-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
