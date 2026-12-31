#!/usr/bin/env bash
# Açık benzeticideki uygulamayı gezer, ekranları $1 klasörüne JPEG olarak yazar (mağazalar saydam PNG almaz).
set -euo pipefail
mkdir -p "$1"
out="$(cd "$1" && pwd)"
cd "$(dirname "$0")"

surum=2.14.0
ozet=8ec4d45b57d8fe1cabac5063fba93fe8badd1b0768a01918be2c192b28b96500
araclar="${RUNNER_TEMP:-/tmp}/maestro-$surum"
if [ ! -d "$araclar" ]; then
    curl -fsSL -o "$araclar.zip" "https://github.com/mobile-dev-inc/maestro/releases/download/cli-$surum/maestro.zip"
    echo "$ozet  $araclar.zip" | shasum -a 256 -c -
    unzip -q "$araclar.zip" -d "$araclar"
fi

export MAESTRO_CLI_NO_ANALYTICS=1
# iPhone sürücüsü yoğun makinede varsayılan 2 dakikadan geç hazır oluyor; geç kalan sürücü ikinci denemeyi de bozuyor.
export MAESTRO_DRIVER_STARTUP_TIMEOUT=300000
# Kur 15 dakika güncel sayılır, derleme daha uzun sürer; eksik ya da eski kurda net varlık ekranı uyarı gösterir. Sayılar örnektir.
# Örnek veri de her turda baştan yazılır: yarıda kalan tur hesap açmış ya da dili değiştirmiş olabilir. Önce eski kurlar
# silinir; yoksa örnek altın alışverişleri aşağıdaki kurla yazılır.
veri() {
    php ../../artisan tinker --execute='
        DB::table("market_rate_days")->delete();
        Artisan::call("db:seed", ["--class" => "DemoSeeder", "--force" => true]);
        $quotes = fn ($at) => array_map(fn ($s) => new App\Domain\Market\Quote($s, $s->isCurrency() ? 513032 : 408870000, $s->isCurrency() ? 514232 : 418870000, -125, "truncgil", $at), App\Domain\Market\MarketSymbol::cases());
        $now = Carbon\CarbonImmutable::now("UTC");
        foreach (range(0, 11) as $i) { app(App\Services\Market\RateHistory::class)->record($quotes($now->startOfMonth()->subMonthsNoOverflow($i)->subDay())); }
        app(App\Services\Market\MarketRates::class)->store($quotes($now));'
}
gez() { veri && "$araclar/maestro/bin/maestro" test --test-output-dir="$out/gunluk" ekranlar.yaml; }
# Benzeticinin sürücüsü CI'da ara sıra düşüyor. Gerçek hata ikinci denemede de kalır; ilkinin günlüğü silinmez.
gez || { echo "::warning::İlk tur düştü, bir kez daha deneniyor."; gez; }

export HEDEF="$out"
find "$out/gunluk" -name '??-[0-9]*-*.png' -print0 | sort -z | xargs -0 php -r '
    foreach (array_slice($argv, 1) as $png) {
        imagejpeg(imagecreatefrompng($png), getenv("HEDEF")."/".basename($png, ".png").".jpg", 92);
    }'
test "$(find "$out" -maxdepth 1 -name '*.jpg' | wc -l)" -eq 40
