#!/bin/sh
# FinanceMaster kapsayıcı girişi: ayarları denetler, önbellekleri kurar,
# istenirse veritabanı göçlerini çalıştırır, sonra asıl komutu başlatır.
set -eu

fail() {
    echo "financemaster: $*" >&2
    exit 1
}

# Veritabanı bilgileri MySQL kapsayıcısıyla aynı değişkenlerden gelir (tek kaynak).
export DB_DATABASE="${DB_DATABASE:-${MYSQL_DATABASE:-}}"
export DB_USERNAME="${DB_USERNAME:-${MYSQL_USER:-}}"
export DB_PASSWORD="${DB_PASSWORD:-${MYSQL_PASSWORD:-}}"
[ -n "$DB_PASSWORD" ] || fail "Veritabanı parolası tanımlı değil (MYSQL_PASSWORD)."

[ -n "${APP_KEY:-}" ] || fail "APP_KEY tanımlı değil. Üretmek için: docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show"

if [ "${APP_ENV:-production}" = "production" ] && [ "${APP_DEBUG:-false}" = "true" ]; then
    fail "Üretimde APP_DEBUG=true kullanılamaz (hata ayrıntıları dışarı sızar)."
fi

# Ayarlar, rotalar ve olaylar önbelleğe alınır. Ortam değişkenleri bu anda
# okunur; değiştiğinde kapsayıcıyı yeniden başlatmak yeter.
php artisan config:cache --no-interaction >/dev/null
php artisan route:cache --no-interaction >/dev/null
php artisan event:cache --no-interaction >/dev/null
# Derlenmiş görünümler storage biriminde değil kapsayıcının içindedir
# (VIEW_COMPILED_PATH): birim güncellemede eski sürümün görünümlerini taşır,
# ayrıca app, worker ve scheduler birbirininkini silerdi.
php artisan view:cache --no-interaction >/dev/null

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    attempt=1
    until php artisan migrate --force --no-interaction; do
        [ "$attempt" -ge 10 ] && fail "Veritabanı göçleri 10 denemede çalıştırılamadı."
        echo "financemaster: veritabanı hazır değil, yeniden denenecek ($attempt/10)…" >&2
        attempt=$((attempt + 1))
        sleep 3
    done
fi

exec "$@"
