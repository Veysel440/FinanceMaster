# Paylaşımlı sunucuya kurulum (cPanel)

FinanceMaster'ı Node.js ve Docker olmadan, sıradan bir cPanel hesabında
`https://ornek.com/finans` adresine kurar. Gerekçeler:
[ADR 0033](adr/0033-paylasimli-barindirma.md). Kendi sunucunuz varsa
[Docker ile kurulum](canliya-alma.md) daha fazlasını sunar.

## Önce bakın

| Gerekli | Nerede bakılır |
|---------|----------------|
| PHP 8.3 ya da 8.4 (hem site hem komut satırı) | cPanel → MultiPHP Manager / Select PHP Version |
| Uzantılar: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `xmlreader`, `zip`, `zlib` (çoğu hazır gelir; `sodium` yalnızca şifreli yedek için; `opcache` hız için önerilir) | Select PHP Version → Extensions |
| MySQL 8.4 ya da MariaDB 10.6 (testler ikisinde de geçer) | cPanel → MySQL Databases |
| Cron (en geç 5 dakikada bir) | cPanel → Cron Jobs |
| Alan adında geçerli SSL | cPanel → SSL/TLS Status |

> Site HTTPS'te açıldığında tarayıcılar alan adını bir yıl boyunca yalnızca
> HTTPS ile açar (HSTS). Aynı alan adındaki öteki siteler de HTTPS'te
> çalışıyor olmalı. Alt dizinde (`/finans`) alt alanlar etkilenmez; **kökte
> kurulumda bütün alt alanlar da kapsanır**.

`proc_open` kapalı olabilir; uygulama yine çalışır, ama PDF ekstre okunamaz
(CSV ve Excel okunur) ve yedek panelden alınır.

## Hesapta başka siteler varsa

PHP sürümünü panelden değiştirmek hesaptaki **bütün** siteleri etkileyebilir.
Varsayılan sürüm 8.3 ya da 8.4 ise hiçbir şey değiştirmeyin: paket ikisinde de
çalışır. Varsayılan daha eskiyse ve sunucu CloudLinux + LiteSpeed ise sürümü
yalnızca web klasöründe seçen paketi üretin:

```
php scripts/paket.php --alt-php=83
```

Bu, klasörün `.htaccess` dosyasına bir `AddHandler` satırı ekler; öteki siteler
varsayılan sürümde kalır. Dikkat edilecekler:

- **Uzantılar sürüme göre ayrıdır.** Bir sürümde açık olan uzantı ötekinde kapalı
  olabilir (Natro'da 8.3'ünkiler açık, 8.4'ünkilerin çoğu kapalıydı).
- **Komut satırı da aynı sürüm olmalı.** `.htaccess` cron'u etkilemez; komutlarda
  tam yolu yazın: `/opt/alt/php83/usr/bin/php`.
- **Siteler birbirinden yalıtılmış olmayabilir.** Aynı hesaptaki başka bir site
  ele geçirilirse `.env` ve veritabanı da okunabilir. Böyle bir hesapta yalnızca
  tanıtım (demo) çalıştırın; gerçek finans verisi girmeyin.

## 1. Paketi hazırlayın (kendi bilgisayarınızda)

```
composer install
npm ci
php scripts/paket.php
```

Web klasörü farklıysa: `--web=httpdocs/finans`, kökte kurulum için
`--web=public_html`. Composer komut olarak kurulu değilse:
`--composer=/yol/composer.phar`.

Paket son commit'ten üretilir; kaydedilmemiş değişiklik varsa komut durur. Çıktı
`dist/financemaster-<commit>.zip` (`--alt-php=83` ile `…-alt83.zip`) ve `.sha256`
dosyasıdır. Pakette `.env`, test, kullanıcı dosyası ya da geliştirme aracı yoktur.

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
3. Adresi (`APP_URL`, `FRONTEND_URL`, `SESSION_PATH`), `DB_*`, `MAIL_*`,
   `PRIVACY_CONTACT` ve uyarıların gideceği `OPS_ALERT_EMAIL` alanlarını doldurun.

Dosyadaki varsayılanlar tanıtım içindir: demo açık, kayıt kapalı. Parolaları ve
`.env` içeriğini kimseyle paylaşmayın.

Hazır kategorileri (Maaş, Market, Fatura…) demo hesabı oluşturur. Demo hiç
açılmayacaksa kullanıcılar kendi kategorilerini ekler.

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
göre değişir, sitedekiyle aynı olduğundan emin olun (ör. `/opt/alt/php83/usr/bin/php` ya da
`/opt/cpanel/ea-php84/root/usr/bin/php`).

> `key:generate` yalnızca ilk kurulumda çalıştırılır. `APP_KEY` değişirse iki
> adımlı doğrulama anahtarları ve oturumlar açılamaz. `APP_KEY`'i ayrı ve
> güvenli bir yerde saklayın.

## 5. Cron

```
* * * * * cd /home/hesap/financemaster && /php84/yolu artisan schedule:run >/dev/null 2>&1
```

Panel dakikalık cron'a izin vermiyorsa `*/5` kullanın: hiçbir görev kaçmaz,
e-postalar en fazla beş dakika gecikir. Altın ve döviz fiyatını o arada açık
sayfa kendisi yeniler.

Hisse araması kapalı gelir. Açmak için `.env` içinde `STOCKS_ENABLED=true` yapıp `php artisan optimize`
çalıştırın; liste bir saat içinde kendiliğinden alınır. Beklememek için `php artisan finance:sync-stocks`
(yaklaşık iki dakika sürer).

## 6. Denetim

`php artisan finance:hosting:check` hiçbir şeyi değiştirmez ve hiçbir ayarın
değerini göstermez. `0 hata` görmelisiniz. Cron satırı ilk birkaç dakika uyarı
verebilir. Sonra tarayıcıda:

- `https://ornek.com/finans` giriş sayfasını açar, demo çalışır;
- `https://ornek.com/finans/.env` ve `https://ornek.com/financemaster/.env` 404
  verir.

## Güncelleme

1. `php artisan down`, ardından panelden Cron görevini durdurun.
2. Panelden veritabanının yedeğini alın ve indirin; `financemaster/.env` ile
   `financemaster/storage/app` klasörünün de bir kopyasını alın. Yedek bakım modundan
   **sonra** alınır: yoksa arada girilen kayıt yedekte olmaz.
3. `financemaster` klasörünün adını `financemaster-eski`, `public_html/finans`
   klasörününkini `finans-eski` yapın; yeni paketi açın. Üzerine açmayın: silinmiş
   eski dosyalar kalır.
4. Yeni klasörde hemen `php artisan down` çalıştırın. Bakım işareti eski klasörde
   kaldı; yoksa site ve cron, göçler bitmeden yeni kodla çalışır.
5. `.env` dosyasını ve `storage/app` içeriğini eski klasörden yenisine kopyalayın.
6. Sırayla; biri hata verirse sonrakine geçmeyin:

   ```bash
   cd ~/financemaster
   php artisan finance:ledger:check      # salt okunur, göçlerden önce de çalışır; çıkış kodu 0 olmalı
   php artisan migrate:status --pending  # bekleyen göç sayısını not edin: geri dönüşte gerekir
   php artisan migrate --force
   php artisan migrate:status --pending  # bekleyen olmamalı
   php artisan finance:ledger:check
   php artisan optimize
   php artisan up
   ```

   İlk denetim eski sürümde "Tablosu henüz olmayan … kural atlandı" diyebilir; o tablolar göçle gelir,
   ikinci denetimde bu satır çıkmamalı.

7. Cron görevini yeniden açın; birkaç dakika sonra `php artisan finance:hosting:check`.
8. Her şey yolundaysa eski klasörleri silin. `finans-eski` web'den erişilebilir
   durumdadır; bekletmeyin.

**Geri dönüş.** Yalnızca klasörleri geri çevirmek yetmez: eski sürüm yeni şemaya transfer
yazamaz.

- *Site açılmadıysa:* **yeni** klasörde `php artisan migrate:rollback --force --step=SAYI`
  (6. adımda not ettiğiniz bekleyen göç sayısı; fazlası önceki sürümün tablosunu siler),
  sonra klasör adlarını geri çevirin ve `php artisan up`.
- *Yeni kayıt girildiyse ya da geri alma durursa:* veritabanını panelden boşaltıp 2. adımdaki
  yedeği yükleyin, klasör adlarını geri çevirin, `php artisan up`. Yedekten sonraki kayıtlar kaybolur.

## Yedek

`proc_open` kapalıysa `BACKUP_ENABLED=false` kalır. Panelde veritabanı ve ana
dizin yedeğini düzenli açın ve bir kopyasını başka yerde tutun. Bu yedekler
uygulamanın şifreli yedeği (ADR 0016) gibi şifreli **değildir**.

## Sorun giderme

| Belirti | Neden |
|---------|-------|
| Tarayıcı sayfa yerine `index.php` indiriyor | Sunucu `--alt-php` satırını tanımıyor; paketi o seçenek olmadan üretin ve sürümü panelden seçin |
| `1071 Specified key was too long` | Tablolar MyISAM olarak açılıyor: paket eski, yenisini kurun |
| 500, boş sayfa | PHP sürümü ya da uzantı. `finance:hosting:check`; günlük: `financemaster/storage/logs` |
| Girişten sonra yine giriş sayfası | `SESSION_PATH` adresle aynı değil ya da site HTTP'de açılıyor |
| Ayar değişikliği etkisiz | `php artisan optimize` yeniden çalıştırılmalı |
| E-posta gelmiyor | Cron çalışmıyor ya da `QUEUE_VIA_SCHEDULE=false` |
| "Paket dosyaları: … eksik" | Yükleme yarım kalmış; arşivi yeniden yükleyip açın |
| `/finans` sayfaları 404 | `.htaccess` yüklenmemiş (gizli dosyaları göster) ya da `mod_rewrite` kapalı |
