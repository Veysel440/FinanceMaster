#!/usr/bin/env bash
# Çalışan Docker yığınını dışarıdan denetler (CI ve yerel):
#
#   bash docker/duman-testi.sh [http://localhost:8080] [blade|next]
#
# Yığın COMPOSE_FILE / COMPOSE_PROJECT_NAME ile seçilir. Kullanıcı ya da kayıt
# oluşturmaz; storage'a yazdığı deneme dosyasını siler.
set -euo pipefail

base="${1:-http://localhost:8080}"
ui="${2:-blade}"
tmp="$(mktemp -d)"
probe="duman-$$.php"
since="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

cleanup() {
    docker compose exec -T app rm -f "/app/storage/app/public/$probe" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT

fail() { echo "✗ $*" >&2; exit 1; }
ok() { echo "✓ $*"; }

status() {
    local code
    code="$(curl -s -o /dev/null -w '%{http_code}' "$base$1")"
    [ "$code" = "$2" ] || fail "$1 → $code (beklenen $2)"
    ok "$1 → $code"
}

# dosya <yol> <içerik türü deseni> <Cache-Control deseni>
asset() {
    curl -sS -D "$tmp/basliklar" -o /dev/null "$base$1"
    grep -qE '^HTTP/[0-9.]+ 200' "$tmp/basliklar" || fail "$1 200 dönmedi"
    grep -qiE "^content-type: *($2)" "$tmp/basliklar" || fail "$1 içerik türü yanlış: $(grep -i '^content-type' "$tmp/basliklar")"
    grep -qiE "^cache-control:.*$3" "$tmp/basliklar" || fail "$1 Cache-Control yanlış: $(grep -i '^cache-control' "$tmp/basliklar")"
    ok "$1 (tür ve önbellek)"
}

status /up 200
status /login 200
status /api/v1/profile 401
status /sanctum/csrf-cookie 204
for hidden in /.env /.htaccess /.git/config /storage/.env; do status "$hidden" 404; done

for page in /login /api/v1/profile; do
    ! curl -sI "$base$page" | grep -iE '^(server|x-powered-by):' || fail "$page sunucu bilgisini sızdırıyor"
done
ok "Server / X-Powered-By yok"

# storage altındaki .php metin olarak döner, çalışmaz.
docker compose exec -T app sh -c "echo '<?php echo 6*7;' > /app/storage/app/public/$probe"
body="$(curl -s "$base/storage/$probe")"
[ "$body" = '<?php echo 6*7;' ] || fail "/storage altındaki .php dosyası olduğu gibi dönmedi"
ok "/storage altında PHP çalışmıyor"

curl -s -c "$tmp/cerez" -o "$tmp/giris.html" "$base/login"
if [ "$ui" = blade ]; then
    grep -q 'name="_token"' "$tmp/giris.html" || fail "/login Blade sayfası değil"
    ! grep -q '/_next/' "$tmp/giris.html" || fail "/login Next.js'ten geliyor"

    mapfile -t assets < <(grep -oE '/build/assets/[A-Za-z0-9_.-]+\.(css|js)' "$tmp/giris.html" | sort -u)
    [[ "${assets[*]}" == *.css* && "${assets[*]}" == *.js* ]] || fail "/login CSS ve JS'e bağlanmıyor"
    for path in "${assets[@]}"; do
        case "$path" in
            *.css) asset "$path" 'text/css' 'immutable' ;;
            *) asset "$path" '(text|application)/javascript' 'immutable' ;;
        esac
    done
    font="$(curl -s "$base$(printf '%s\n' "${assets[@]}" | grep '\.css$' | head -1)" | grep -oE '[A-Za-z0-9_-]+\.woff2' | head -1)"
    asset "/build/assets/$font" 'font/woff2' 'immutable'
    asset /manifest.webmanifest 'application/manifest\+json' 'max-age=3600'
    asset /sw.js '(text|application)/javascript' 'no-store'
    asset /pwa/icon-192.png 'image/png' 'max-age=3600'
    status /build/assets/yok.js 404
    status /yok.php 404
    # Sayfanın kendi formu: oturum çerezi ve CSRF bu kökende çalışıyorsa hatalı
    # parola /login'e döner, çalışmıyorsa 419 olur.
    token="$(grep -oE 'name="_token" value="[^"]+"' "$tmp/giris.html" | head -1 | sed -E 's/.*value="([^"]+)"/\1/')"
    code="$(curl -s -b "$tmp/cerez" -o /dev/null -w '%{http_code}' -H "Referer: $base/login" \
        --data-urlencode "_token=$token" -d 'email=yok@example.test' -d 'password=yanlis-parola' "$base/login")"
    [ "$code" = 302 ] || fail "giriş formu → $code (beklenen 302)"
    ok "giriş formu oturum ve CSRF ile çalışıyor"
else
    grep -q '/_next/' "$tmp/giris.html" || fail "/login Next.js sayfası değil"
    ok "/login Next.js'ten geliyor"
fi

# Sorgu değerleri ve Referer günlüğe düşmemeli; yolun kendisi düşmeli (yoksa
# günlük hiç yazılmıyordur ve denetim boşa geçer).
secret="GIZLI$$"
curl -s -o /dev/null -H "Referer: $base/transactions?search=$secret" -H "Cookie: x=$secret" -H "Authorization: Bearer $secret" \
    "$base/sifre-yenile?token=$secret&email=$secret%40example.test"
curl -s -o /dev/null "$base/transactions?search=$secret"
curl -s -o /dev/null "$base/email-dogrula?token=$secret"
curl -s -o /dev/null "$base/storage/yok.png?token=$secret"
sleep 2
docker compose logs --no-color --since "$since" > "$tmp/gunluk"
grep -q '"uri":"/sifre-yenile"' "$tmp/gunluk" || fail "erişim günlüğü yazılmıyor"
! grep -q "$secret" "$tmp/gunluk" || fail "sorgu ya da başlık değeri günlükte görünüyor"
ok "günlükte sorgu, Referer, çerez ve yetki değeri yok"

running="$(docker compose ps --status running --services)"
for service in app mysql scheduler worker; do
    grep -qx "$service" <<<"$running" || fail "$service çalışmıyor"
done
ok "worker ve scheduler çalışıyor"
echo "Duman testi geçti ($ui)."
