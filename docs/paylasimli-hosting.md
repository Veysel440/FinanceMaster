# Paylaşımlı sunucuya kurulum (cPanel)

FinanceMaster'ı Node.js ve Docker olmadan, sıradan bir cPanel hesabında
`https://ornek.com/finans` adresine kurar. Gerekçeler:
[ADR 0033](adr/0033-paylasimli-barindirma.md). Kendi sunucunuz varsa
[Docker ile kurulum](canliya-alma.md) daha fazlasını sunar.

## Önce bakın

| Gerekli | Nerede bakılır |
|---------|----------------|
| PHP 8.4 (hem site hem komut satırı) | cPanel → MultiPHP Manager / Select PHP Version |
| Uzantılar: `bcmath`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `xmlreader`, `zip` (`sodium` yalnızca şifreli yedek için; `opcache` hız için önerilir) | Select PHP Version → Extensions |
| MySQL 8.4 ya da MariaDB 10.6 (testler ikisinde de geçer) | cPanel → MySQL Databases |
| Cron (en geç 5 dakikada bir) | cPanel → Cron Jobs |
| Alan adında geçerli SSL | cPanel → SSL/TLS Status |

> Site HTTPS'te açıldığında tarayıcılar alan adını bir yıl boyunca yalnızca
> HTTPS ile açar (HSTS). Aynı alan adındaki öteki siteler de HTTPS'te
> çalışıyor olmalı. Alt alanlar etkilenmez.

`proc_open` kapalı olabilir; uygulama yine çalışır, ama PDF ekstre okunamaz
(CSV ve Excel okunur) ve yedek panelden alınır.

## Hesapta başka siteler varsa

PHP sürümünü panelden değiştirmek hesaptaki **bütün** siteleri etkileyebilir.
CloudLinux + LiteSpeed sunucuda (Natro böyledir) 8.4'ü yalnızca web klasöründe
seçen paketi üretin:

```
php scripts/paket.php --alt-php=84
```

Bu, klasörün `.htaccess` dosyasına bir `AddHandler` satırı ekler; öteki siteler
varsayılan sürümde kalır. Dikkat edilecekler:

- **Uzantılar sürüme göre ayrıdır.** 8.3'te açık olan uzantı 8.4'te kapalı
  olabilir. Varsayılan sürümü değiştirmeden yalnızca 8.4 için açılmasını
  barındırma desteğinden isteyin.
- **Komut satırı da 8.4 olmalı.** `.htaccess` cron'u etkilemez; komutlarda tam
  yolu yazın: `/opt/alt/php84/usr/bin/php`.
- **Siteler birbirinden yalıtılmış olmayabilir.** Aynı hesaptaki başka bir site
  ele geçirilirse `.env` ve veritabanı da okunabilir. Böyle bir hesapta yalnızca
  tanıtım (demo) çalıştırın; gerçek finans verisi girmeyin.

Natro'da 15 Aralık 2026'da geçici bir dosyayla denendi: yalnızca bu klasörde
PHP 8.4.28 çalıştı, cron dakikada bir kurulabiliyordu, `proc_open`, `exec` ve
`symlink` kapalıydı, 8.4'ün uzantılarının çoğu kapalı geldi.

## 1. Paketi hazırlayın (kendi bilgisayarınızda)

```
composer install
npm ci
php scripts/paket.php
```

Web klasörü farklıysa: `--web=httpdocs/finans`, kökte kurulum için
`--web=public_html`. Composer komut olarak kurulu değilse:
`--composer=/yol/composer.phar`.

Çıktı `dist/financemaster-<commit>.zip` ve `.sha256` dosyasıdır. Pakette `.env`,
test, kullanıcı dosyası ya da geliştirme aracı yoktur.

## 2. Yükleyin

Arşivi hesabın **ana dizinine** (`/home/hesap`) yükleyip orada açın:

```
/home/hesap/
├── financemaster/          uygulama — internetten erişilemez
└── public_html/finans/     yalnızca index.php, stiller ve simgeler
```

`financemaster` klasörünü `public_html` içine **taşımayın**: `.env` oradadır.

## 3. Ayarlar

1. cPanel'de bir veritabanı ve yalnızca ona yetkili bir kullanıcı oluşturun.
2. `financemaster/.env.example` dosyasını `.env` adıyla kopyalayın ve dosya
   iznini **600** yapın.
3. Adresi (`APP_URL`, `FRONTEND_URL`, `SESSION_PATH`), `DB_*`, `MAIL_*` ve
   `PRIVACY_CONTACT` alanlarını doldurun.

Dosyadaki varsayılanlar tanıtım içindir: demo açık, kayıt kapalı. Parolaları ve
`.env` içeriğini kimseyle paylaşmayın.

## 4. İlk çalıştırma

Terminal varsa sırayla:

```
cd ~/financemaster
php artisan key:generate --force
php artisan migrate --force
php artisan optimize
php artisan finance:hosting:check
```

Terminal yoksa aynı komutları Cron Jobs'ta geçici bir görevle bir kez
çalıştırın, çıktı e-postayla gelir; sonra görevi **silin**. `php` yolu sunucuya
göre değişir, 8.4 olduğundan emin olun (ör. `/opt/alt/php84/usr/bin/php` ya da
`/opt/cpanel/ea-php84/root/usr/bin/php`).

> `key:generate` yalnızca ilk kurulumda çalıştırılır. `APP_KEY` değişirse iki
> adımlı doğrulama anahtarları ve oturumlar açılamaz. `APP_KEY`'i ayrı ve
> güvenli bir yerde saklayın.

## 5. Cron

```
* * * * * cd /home/hesap/financemaster && /php84/yolu artisan schedule:run >/dev/null 2>&1
```

Panel dakikalık cron'a izin vermiyorsa `*/5` kullanın: hiçbir görev kaçmaz,
e-postalar en fazla beş dakika gecikir.

## 6. Denetim

`php artisan finance:hosting:check` hiçbir şeyi değiştirmez ve hiçbir ayarın
değerini göstermez. `0 hata` görmelisiniz. Cron satırı ilk birkaç dakika uyarı
verebilir. Sonra tarayıcıda:

- `https://ornek.com/finans` giriş sayfasını açar, demo çalışır;
- `https://ornek.com/finans/.env` ve `https://ornek.com/financemaster/.env` 404
  verir.

## Güncelleme

1. Panelden veritabanının ve `financemaster/.env` ile `financemaster/storage/app`
   yedeğini alın.
2. `php artisan down`
3. `financemaster` klasörünün adını `financemaster-eski`, `public_html/finans`
   klasörününkini `finans-eski` yapın; yeni paketi açın. Üzerine açmayın: silinmiş
   eski dosyalar kalır. Bu arada site kısa süre kapalıdır.
4. `.env` dosyasını ve `storage/app` içeriğini eski klasörden yenisine kopyalayın.
5. `php artisan migrate --force`, `php artisan optimize`,
   `php artisan finance:hosting:check`
6. Her şey yolundaysa eski klasörleri silin. `finans-eski` web'den erişilebilir
   durumdadır; bekletmeyin.

Geri dönüş: klasör adlarını geri çevirin, gerekirse veritabanı yedeğini yükleyin,
`php artisan up`.

## Yedek

`proc_open` kapalıysa `BACKUP_ENABLED=false` kalır. Panelde veritabanı ve ana
dizin yedeğini düzenli açın ve bir kopyasını başka yerde tutun. Bu yedekler
uygulamanın şifreli yedeği (ADR 0016) gibi şifreli **değildir**.

## Sorun giderme

| Belirti | Neden |
|---------|-------|
| Tarayıcı sayfa yerine `index.php` indiriyor | Sunucu `--alt-php` satırını tanımıyor; paketi o seçenek olmadan üretin ve sürümü panelden seçin |
| 500, boş sayfa | PHP sürümü ya da uzantı. `finance:hosting:check`; günlük: `financemaster/storage/logs` |
| Girişten sonra yine giriş sayfası | `SESSION_PATH` adresle aynı değil ya da site HTTP'de açılıyor |
| Ayar değişikliği etkisiz | `php artisan optimize` yeniden çalıştırılmalı |
| E-posta gelmiyor | Cron çalışmıyor ya da `QUEUE_VIA_SCHEDULE=false` |
| "Paket dosyaları: … eksik" | Yükleme yarım kalmış; arşivi yeniden yükleyip açın |
| `/finans` sayfaları 404 | `.htaccess` yüklenmemiş (gizli dosyaları göster) ya da `mod_rewrite` kapalı |
