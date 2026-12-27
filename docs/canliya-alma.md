# Ücretsiz canlıya alma (tanıtım sunucusu)

Bu rehber FinanceMaster'ı **para ödemeden**, HTTPS ile ve herkese açık bir
**demo sunucusu** olarak yayına alır. Ziyaretçiler yalnızca geçici demo
hesabıyla dener; yeni hesap açma kapalıdır. Bu yüzden sunucuya gerçek
finansal veri girmez.

| Parça | Hizmet | Ücret |
|-------|--------|-------|
| Sunucu | Oracle Cloud **Always Free** (ARM, Ubuntu) | Ücretsiz (kart doğrulaması istenir, ücret çekilmez) |
| Alan adı | **DuckDNS** alt alan adı (`ad.duckdns.org`) | Ücretsiz |
| HTTPS | Let's Encrypt, `compose.public.yaml` içindeki Caddy alır ve yeniler | Ücretsiz |
| E-posta (isteğe bağlı) | Brevo SMTP (günde 300 e-posta) | Ücretsiz |
| Erişilebilirlik takibi | UptimeRobot (5 dakikada bir `/up`) | Ücretsiz |

> Kendi alan adın varsa DuckDNS yerine onu kullanabilirsin; adımlar aynıdır.
> Bu belgedeki ücretsiz plan koşulları değişebilir; hesap açarken
> hizmetin güncel koşullarını oku.

---

## 1. Oracle Cloud'da sunucu aç

1. <https://www.oracle.com/cloud/free/> adresinden hesap aç. **Ana bölgeni**
   (home region) dikkatli seç: Always Free kaynakları yalnızca orada açılır.
2. **Compute → Instances → Create instance**:
   - Image: **Canonical Ubuntu 24.04**
   - Shape: **Ampere (VM.Standard.A1.Flex)**, 2 OCPU, 12 GB bellek
     (Always Free sınırları içinde)
   - SSH anahtarı: kendi açık anahtarını yükle ya da Oracle'ın ürettiğini
     indir (bu dosyayı kimseyle paylaşma).
   - "Out of capacity" hatası alırsan birkaç saat sonra ya da başka bir
     erişilebilirlik alanında (AD) yeniden dene.
3. Sunucunun **genel IP adresini** not al.
4. **Networking → Virtual cloud network → Security list → Ingress rules**:
   `0.0.0.0/0` için TCP **80** ve **443** aç. SSH (22) zaten açıktır.

> Oracle, uzun süre neredeyse hiç işlemci kullanmayan Always Free
> sunucuları geri alabileceğini söylüyor. Demo sunucusunun düzenli
> ziyaret alması ve zamanlanmış işler bu riski azaltır, sıfırlamaz;
> yedekleri sunucu dışında da tut (§8).

## 2. Ücretsiz alan adı (DuckDNS)

1. <https://www.duckdns.org> adresinde giriş yap, bir alt alan adı al
   (ör. `financemaster-demo`).
2. "current ip" alanına Oracle sunucusunun genel IP'sini yaz, **update ip**.
3. Birkaç dakika sonra kendi bilgisayarında denetle:

   ```bash
   nslookup financemaster-demo.duckdns.org   # sunucunun IP'si dönmeli
   ```

## 3. Sunucuyu hazırla

```bash
ssh ubuntu@<SUNUCU_IP>

sudo apt update && sudo apt -y upgrade

# Oracle'ın Ubuntu imajı INPUT zincirinde 22 dışını reddeder; 80/443 açılır.
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
sudo netfilter-persistent save

# Docker (resmî depo, compose eklentisiyle)
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker ubuntu
exit   # yeniden bağlan ki grup üyeliği geçerli olsun
```

Yeniden bağlandıktan sonra `docker compose version` en az **2.24**
olmalı (`compose.public.yaml` içindeki `!reset` için).

## 4. Depoyu çek ve ayarları doldur

```bash
git clone https://github.com/Veysel440/FinanceMaster.git
cd FinanceMaster

# Bu sunucuda her docker compose komutu iki dosyayı birlikte kullanır.
# 1 GB RAM'li sunucuda üçüncüsünü de ekle: ...:compose.small.yaml
# (aşağıda "Küçük sunucu"). Eski Next.js arayüzü istenirse compose.next.yaml
# da eklenir; varsayılan arayüz Blade'dir (ADR 0044).
echo 'export COMPOSE_FILE=compose.yaml:compose.public.yaml' >> ~/.bashrc
source ~/.bashrc

cp .env.docker.example .env.docker
cp .env.public.example .env.public
chmod 600 .env.docker .env.public
```

`.env.public`:

```dotenv
PUBLIC_DOMAIN=financemaster-demo.duckdns.org
```

`.env.docker` içinde değiştirilecek satırlar (alan adını kendininkiyle
değiştir):

```dotenv
APP_KEY=                      # aşağıdaki komutla üret
MYSQL_PASSWORD=               # aşağıdaki komutla üret
APP_URL=https://financemaster-demo.duckdns.org
FRONTEND_URL=https://financemaster-demo.duckdns.org
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=financemaster-demo.duckdns.org   # yalnızca Next.js arayüzü kullanır
CORS_ALLOWED_ORIGINS=https://financemaster-demo.duckdns.org
TRUSTED_PROXIES=172.30.0.10   # yalnızca ön kapı (compose.public.yaml)

# Tanıtım sunucusu: yalnızca demo
REGISTRATION_ENABLED=false
DEMO_MODE=true

# §8'deki anahtarı üretmeyecekseniz: anahtarsız yedek her gece hata verir
BACKUP_ENABLED=false
```

İsteğe bağlı satırlar: `STOCKS_ENABLED=true` (BIST hisse araması; fiyat içermez), `EVDS_API_KEY`
(resmî TÜFE'yi kendiliğinden alır), `MARKET_RATES_ENABLED=false` (altın ve dövizi kapatır), `PUSH_ENABLED=true`
(mobil uygulamaya anlık bildirim; önce [ADR 0083](adr/0083-anlik-bildirim-ve-uygulama-kilidi.md)'teki hesaplar açılır).
Hisse aramasını herkese açmadan önce [tehdit modelindeki](tehdit-modeli.md#6-canlıya-alma-denetim-listesi)
OpenFIGI maddesine bakın.

Gizli değerleri üret ve dosyaya yaz (ekrana basmadan):

```bash
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env.docker
sed -i "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=$(openssl rand -hex 24)|" .env.docker
```

> `.env.docker` ve `.env.public` depoya girmez (`.gitignore`). Bu
> değerleri kimseyle paylaşma; ekran görüntüsüne de alma.

## 5. Başlat

```bash
docker compose up -d --build --wait --wait-timeout 900
docker compose ps
```

ARM sunucuda ilk derleme 10–15 dakika sürebilir. `tls` kapsayıcısı ilk
açılışta Let's Encrypt'ten sertifikayı alır; günlükte görebilirsin:

```bash
docker compose logs tls | grep -i certificate
```

## 6. Dışarıdan denetle

Kendi bilgisayarından:

```bash
D=https://financemaster-demo.duckdns.org
curl -s -o /dev/null -w "%{http_code}\n" $D/up                    # 200
curl -s $D/api/v1/registration                                     # {"data":{"enabled":false}}
curl -s $D/api/v1/demo                                             # "enabled":true
curl -s -o /dev/null -w "%{http_code}\n" http://financemaster-demo.duckdns.org/   # 308 (HTTPS'e)
curl -s -o /dev/null -w "%{http_code}\n" --max-time 5 http://<SUNUCU_IP>:8080/up  # 000 (kapalı olmalı)
curl -sI $D/login | grep -i strict-transport                      # HSTS var
curl -s $D/login | grep -c /build/assets/                          # 0'dan büyük (arayüz derlenmiş)
node finance-master-frontend/scripts/check-csp.mjs $D --same-origin   # CSP denetimi
```

Tarayıcıda alan adını aç, **Kayıt olmadan demoyu dene** ile gir.

## 7. Bağlı hizmetler (isteğe bağlı, ücretsiz)

**UptimeRobot** — <https://uptimerobot.com>: "HTTP(s)" izleyici, adres
`https://…/up`, 5 dakika aralık. Sunucu düşerse e-posta gelir.

**E-posta (Brevo)** — Demo kipinde e-posta gerekmez (demo hesaplarına
e-posta gitmez). `MAIL_MAILER=log` kaldığı sürece `finance:ops:check` "E-posta gönderilmiyor" der ve
1 ile çıkar. Yedek ve görev uyarıları için: Brevo'da hesap aç,
gönderici adresini doğrula, **SMTP & API** sayfasındaki bilgileri
`.env.docker`'a yaz:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=<Brevo SMTP kullanıcı adı>
MAIL_PASSWORD=<Brevo SMTP anahtarı>
MAIL_FROM_ADDRESS=<doğrulanmış gönderici>
```

Ardından `docker compose up -d`.

**Gizlilik bildirimi iletişim adresi** — İstersen `.env.docker`'a
`PRIVACY_CONTACT=ornek@alanadi.com` yaz ve `docker compose up -d` çalıştır.

## 8. Yedek

Demo verisi 24 saatte silindiği için yedek bu sunucuda kritik değildir;
yine de kurulumu denemek için README §5.8'deki anahtar üretme ve
geri yükleme provası adımları burada da aynen çalışır. Gerçek kullanıcı
kabul etmeden önce yedeklerin sunucu dışına kopyalanması şarttır. Şifresiz
yedek seçeneği yoktur: `BACKUP_PUBLIC_KEY` boşsa komut hata verir. Anahtarı
ürettikten sonra `BACKUP_ENABLED=true` yapın.

## 9. Güncelleme

Göçler `app` kapsayıcısı açılırken kendiliğinden çalışır. Sıra bir provada denendi
(24.12.2026: önceki sürüm ve örnek veri, 8 göç; sonra eklenen hisse göçleri bu provada yoktu). Komutlar tek tek çalıştırılır; biri
hata verirse sonrakine geçilmez.

```bash
cd ~/FinanceMaster
git rev-parse HEAD | tee ~/onceki-surum                          # geri dönüş için
docker tag financemaster-app:latest financemaster-app:onceki
git pull --ff-only
docker compose build app                                         # site açık kalır

# Ön denetim: salt okunur, göçlerden önceki şemada da çalışır. Çıkış kodu 0 olmalı.
docker compose run --rm --no-deps -T -e RUN_MIGRATIONS=false app php artisan finance:ledger:check
# Bekleyen göç sayısını not edin: geri dönüşte gerekir.
docker compose run --rm --no-deps -T -e RUN_MIGRATIONS=false app php artisan migrate:status --pending

# Kesinti burada başlar.
docker compose exec -T app php artisan down --retry=60
docker compose exec -T scheduler php artisan finance:backup
docker compose exec -T scheduler php artisan finance:backup:list # son yedek "tamam"; adını not edin
docker compose stop worker scheduler
docker compose up -d --wait                                      # göçler burada çalışır

docker compose exec -T app php artisan migrate:status --pending  # bekleyen olmamalı
docker compose exec -T app php artisan finance:ledger:check
docker compose exec -T app php artisan up
docker compose exec -T scheduler php artisan finance:ops:check   # e-posta kurulu değilse yalnızca onu söyler
```

`BACKUP_PUBLIC_KEY` boşsa yedek alınamaz: önce §8'i yapın.
Site açılmadan önce yedeğin gerçekten açıldığını görmek için README §5.8'deki
`--verify-only` adımını kullanın; gizli anahtarı iş bitince sunucudan silin.

**Ön denetim sorun bulursa** devam etmeyin: göç o kayıtta durur, `app` açılmaz. Komut
kuralı, bozuk kayıt sayısını ve en çok 10 örnek kimliği yazar; kaydı eski sürümün arayüzünden düzeltip
denetimi yeniden çalıştırın.
"Tablosu henüz olmayan … kural atlandı" sorun değildir: o tablolar göçle gelir, göçten sonraki
denetimde bu satır çıkmamalı.

### Geri dönüş

Bakım modu açıkken karar verin: site açılıp yeni kayıt girildikten sonra geri dönüş veri kaybettirir.
Yalnızca kodu geri almak yetmez: eski sürüm yeni şemaya transfer yazamaz.

**A. Site henüz açılmadıysa** göçler geri alınır, veri aynı kalır:

```bash
docker compose exec -T app php artisan down
docker compose stop worker scheduler
docker compose exec -T app php artisan migrate:rollback --force --step=SAYI   # ön denetimde not ettiğiniz sayı
docker tag financemaster-app:onceki financemaster-app:latest
git checkout "$(cat ~/onceki-surum)"
docker compose up -d --no-build --wait
docker compose exec -T app php artisan up
```

`--step` tam olarak bu güncellemede çalışan göç sayısıdır; fazlası önceki sürümün
tablosunu siler. Projelerim göçünün geri alınması proje kayıtlarını siler. Ters kayıt,
döviz bozdurma ya da değişmiş kart ayarı varsa komut durur: `migrate --force` ile yeniden
ileri alın ve B yolunu kullanın.

**B. Yeni kayıt girildiyse** yedeğe dönülür. Yedekten sonraki **bütün** kayıtlar kaybolur
(komut önce o anki durumun da yedeğini alır):

```bash
docker compose exec -T app php artisan down
docker compose stop app worker
docker compose exec -T scheduler sh -c 'umask 077 && cat > /tmp/backup.key' < ~/financemaster-backup.key
docker compose exec scheduler php artisan finance:backup:restore <YEDEK_ADI> --key-file=/tmp/backup.key
docker compose stop scheduler
docker tag financemaster-app:onceki financemaster-app:latest
git checkout "$(cat ~/onceki-surum)"
docker compose up -d --no-build --wait
docker compose exec -T app php artisan up
```

Her şey yolundaysa birkaç gün sonra: `docker image rm financemaster-app:onceki && docker image prune -f`.

### Next.js'li eski kurulumdan geçiş

Önceki sürümlerde arayüz ayrı bir `web` kapsayıcısındaydı; artık Blade arayüzü
`app` içindedir. Bir kez `--remove-orphans` ile güncelle ki eski kapsayıcı
kapansın:

```bash
git pull --ff-only
docker compose up -d --build --wait --remove-orphans
docker image rm financemaster-web:latest   # artık kullanılmayan imaj
```

- Sayfa adresleri aynıdır: e-postalardaki bağlantılar ve yer imleri çalışır.
- Veritabanı, yüklenen dosyalar ve yedekler (birimler) olduğu gibi kalır.
- `.env.docker` aynı kalır. Gizlilik bildiriminde adres gösteriyorsan onu
  `PRIVACY_CONTACT` olarak ekle; derlemedeki `PRIVACY_CONTACT_EMAIL` yalnızca
  Next.js içindir.
- Next.js'te kalmak istersen `COMPOSE_FILE`'a `compose.next.yaml` ekle;
  `--remove-orphans` ve `image rm` gerekmez.

### İzleme

`.env.docker`'da `OPS_ALERT_EMAIL` verilirse görev ve kuyruk hataları
e-postayla gelir. Zamanlayıcının kendisi durursa uyarıyı gönderecek kimse
kalmaz; bu yüzden sunucunun kendi cron'una saatlik bir denetim eklenir.
Cron yalnızca çıktı varsa e-posta gönderir; satır, sorun yoksa hiçbir şey yazmaz.
Bunun için sunucuda e-posta gönderebilen bir program (ör. `msmtp-mta`) ve
crontab'da `MAILTO` gerekir:

```cron
MAILTO=<e-posta adresin>
0 * * * * cd ~/FinanceMaster && out=$(docker compose exec -T scheduler php artisan finance:ops:check 2>&1) || echo "$out"
```

## 10. Gerçek kullanıcı kabul etmeden önce

Bu rehber yalnızca demo içindir. `REGISTRATION_ENABLED=true` yapmadan önce
[tehdit modelindeki canlıya alma denetim listesi](tehdit-modeli.md#6-canlıya-alma-denetim-listesi)
eksiksiz uygulanmalıdır: sunucu dışı yedek ve prova, izleme, e-posta,
gizlilik bildiriminin bu kurulumla uyumu.

Demo hiç açılmadıysa hazır kategoriler (Maaş, Market, Fatura…) yoktur; bir kez ekleyin:

```bash
docker compose exec -T app php artisan db:seed --class=CategorySeeder --force
```

## Küçük sunucu (1 GB RAM)

Google Cloud e2-micro gibi 1 GB RAM'li makinede yığının tamamı belleğe
sığmaz ve takas (swap) kullanılır; istekler yavaşlar. `compose.small.yaml`
yalnızca bellek ayarlarını değiştirir, davranışa dokunmaz:

| Kapsayıcı | Ayar | Etki |
|-----------|------|------|
| `mysql` | `performance_schema` kapalı, InnoDB önbelleği 64 MB, az bağlantı | ~470 MB → ~140 MB (ölçüldü, boş veritabanı) |
| `worker` | İş başına 128 MB üstünde yeniden başlar | Bellek sızıntısı birikmez |

```bash
sed -i 's|^export COMPOSE_FILE=.*|export COMPOSE_FILE=compose.yaml:compose.public.yaml:compose.small.yaml|' ~/.bashrc
source ~/.bashrc
docker compose up -d mysql worker
docker stats --no-stream
```

`compose.next.yaml` da kullanılıyorsa Node yığını en fazla 160 MB'tır
(`WEB_HEAP_MB` ile değişir).

Takas dosyası yine de açık kalsın (4 GB önerilir): imaj derlemesi bellek
ister. Veri büyürse `--innodb-buffer-pool-size` değerini veriden biraz büyük
tut.

Demo hesabını hazırlamak yüzlerce satır yazar; küçük sunucuda bu yarım
dakikayı bulabilir. Zamanlayıcı bu yüzden `DEMO_POOL_SIZE` (varsayılan 3)
hesabı önceden hazırlar; "demoyu dene"ye basan ziyaretçiye hazır hesap
verilir. Havuzun dolduğunu görmek için:

```bash
docker compose exec scheduler php artisan finance:demo-pool
```

## Sorun giderme

| Belirti | Olası neden |
|---------|-------------|
| Sertifika alınamıyor | DNS kaydı sunucuyu göstermiyor; Security list ya da `iptables`'ta 80/443 kapalı |
| Giriş yapınca hemen çıkış | `APP_URL` ya da `SESSION_SECURE_COOKIE` alan adıyla uyumsuz; Next.js arayüzünde ayrıca `SANCTUM_STATEFUL_DOMAINS` |
| Hız sınırları herkese aynı anda takılıyor | `TRUSTED_PROXIES` boş ya da yanlış; Laravel herkesi ön kapının IP'si sanıyor |
| Arayüz biçimsiz görünüyor | İmaj eski ya da yarım derlenmiş; `docker compose up -d --build` |
| `!reset` hatası | `docker compose` 2.24'ten eski; Docker'ı güncelle |
| Demo düğmesi görünmüyor | `DEMO_MODE=true` değil; değiştirdikten sonra `docker compose up -d` |
