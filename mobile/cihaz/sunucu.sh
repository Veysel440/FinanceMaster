#!/usr/bin/env bash
# CI'da benzeticinin bağlanacağı örnek verili sunucu. Veritabanı DB_* değişkenlerindedir.
set -euo pipefail
: "${CI:?Yalnızca CI içindir: .env dosyasının üstüne yazar.}"
cd "$(dirname "$0")/../.."

composer install --no-interaction --no-progress --prefer-dist
cp .env.example .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=CategorySeeder --force
php artisan db:seed --class=DemoSeeder --force
nohup php artisan serve --no-reload --host=0.0.0.0 --port=8000 > sunucu.log 2>&1 &
for _ in $(seq 30); do
    curl -fsS -o /dev/null http://localhost:8000/up && exit 0
    sleep 1
done
tail -n 50 sunucu.log
exit 1
