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
# Kur yoksa net varlık ekranı uyarı gösterir. Sayılar örnektir.
php artisan tinker --execute='foreach (App\Domain\Market\MarketSymbol::cases() as $s) { DB::table("market_rates")->insert(["symbol" => $s->value, "buy" => $s->isCurrency() ? 513032 : 408870000, "sell" => $s->isCurrency() ? 514232 : 418870000, "change" => -125, "source" => "truncgil", "quoted_at" => now(), "fetched_at" => now()]); }'
php artisan db:seed --class=DemoSeeder --force
nohup php artisan serve --no-reload --host=0.0.0.0 --port=8000 > sunucu.log 2>&1 &
for _ in $(seq 30); do
    curl -fsS -o /dev/null http://localhost:8000/up && exit 0
    sleep 1
done
tail -n 50 sunucu.log
exit 1
