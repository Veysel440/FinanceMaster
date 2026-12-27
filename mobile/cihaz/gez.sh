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
"$araclar/maestro/bin/maestro" test --test-output-dir="$out/gunluk" ekranlar.yaml

export HEDEF="$out"
find "$out/gunluk" -name '??-?-*.png' -print0 | xargs -0 php -r '
    foreach (array_slice($argv, 1) as $png) {
        imagejpeg(imagecreatefrompng($png), getenv("HEDEF")."/".basename($png, ".png").".jpg", 92);
    }'
test "$(find "$out" -maxdepth 1 -name '*.jpg' | wc -l)" -eq 16
