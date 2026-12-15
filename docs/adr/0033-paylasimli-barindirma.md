# 0033. Paylaşımlı barındırma

- Durum: Kabul edildi
- Tarih: 2026-12-15

## Bağlam

Arayüz Laravel Blade'e taşındı; uygulama artık Node.js istemiyor ve sıradan bir
cPanel hesabında, hatta bir alt dizinde (`ornek.com/finans`) çalışabilir. Ama
paylaşımlı sunucunun Docker kurulumunda (ADR 0016) olmayan kısıtları var:

- `proc_open`, `exec`, `symlink` çoğu zaman `disable_functions` ile kapalıdır.
  PHP 8'de kapalı işlevi çağırmak istisna değil `Error` verir: kullanıcı 500
  görür. Laravel'in zamanlayıcısı da her görevi `proc_open` ile başlatır.
- Sürekli çalışan kuyruk işçisi yoktur; yalnızca cron vardır.
- Terminal ve Composer olmayabilir; dosyalar arşivle yüklenir.
- Alan adı, hatta sunucu başka sitelerle paylaşılır.

## Karar

### 1. Zamanlayıcı aynı süreçte çalışabilir

`SCHEDULE_MODE=auto` iken `proc_open` yoksa `Schedule` yerine `InlineSchedule`
kurulur. Yalnızca çalıştırma adımı değişir (`Artisan::call`); kilit adı, zaman
dilimi, çıkış kodu ve hata bildirimi Laravel'in `Event` sınıfından gelir.
Arka plan görevleri (demo havuzu, kuyruk) en sona alınır. Patlayan görev
ötekileri durdurmaz. Artisan olmayan komut reddedilir, sessizce atlanmaz.

Bedeli: görevler belleği ve süreyi paylaşır; ölümcül hata (bellek taşması) o
dakikanın kalan görevlerini düşürür. Kilitler süresi dolunca açılır ve
`finance:ops:check` gecikeni bildirir.

### 2. Kuyruğu zamanlayıcı boşaltır

`QUEUE_VIA_SCHEDULE=true` iken dakikada bir `queue:work --stop-when-empty`
çalışır (en fazla 50 sn). Varsayılan kapalıdır: Docker'da ayrı işçi vardır.
Bellek sınırı açıkça 256 MB'tır; aynı süreçte önceki görevlerin belleği de
sayıldığından varsayılan 128 MB işçiyi erken durdurup sahte uyarı üretiyordu.

Bütün görevler beş dakikalık cron'da da yakalanan dakikalara yazılır (test).

### 3. Yalıtım gevşetilmez

`proc_open` yoksa PDF ekstre okunmaz; kullanıcıya CSV ya da Excel yüklemesi
söylenir. PDF'i web sürecinde ayrıştırmak ADR 0031'in korumasını kaldırırdı.
Uygulama içi yedek de açık bir hatayla durur; panelin yedeği kullanılır.

### 4. Alt dizin ve paylaşılan alan adı

- Çerez yolu alt dizindir; aynı alan adındaki öteki sitelere gönderilmez.
- HSTS alt dizinde `includeSubDomains` içermez: ilgisiz alt alanlar
  bağlanmaz. Alan adının kendisi yine bağlanır.
- Profil fotoğrafı, sembolik bağ yapılamıyorsa uygulama rotasından sunulur.
  Ad deseni kapalıdır (40 rastgele karakter + resim uzantısı).
- Laravel'in `local` disk için açtığı imzalı okuma ve yazma rotaları kapatıldı:
  kullanılmıyordu ve özel diski (yedekler dahil) web'e bağlıyordu.

### 5. Paket ve denetim

`scripts/paket.php` son commit'ten iki klasörlü bir arşiv üretir: uygulama web
kökünün **dışında**, web klasöründe yalnızca herkese açık dosyalar. İzin
listesiyle çalışır; `.env`, anahtar, döküm, günlük, çalışma verisi ya da
doldurulmuş parola bulursa arşivi yazmaz. Aynı commit aynı içeriği verir.

`finance:hosting:check` sunucuda sürüm, uzantı, ayar, izin, dosya bütünlüğü,
veritabanı ve cron'u denetler; hiçbir ayarın değerini yazmaz.

### 6. Hesaptaki öteki sitelere dokunulmaz

Bir hesapta onlarca site aynı PHP ayarını paylaşabilir. `--alt-php=83` ile
üretilen paket sürümü yalnızca web klasörünün `.htaccess` dosyasında seçer.

### 7. MariaDB 10.6

cPanel sunucularında çoğunlukla MariaDB vardır. Test takımı MySQL 8.4'ün yanında
MariaDB 10.6'da da çalışır; eşzamanlı birikim, geri alma ve gerçek kilitlenme
testleri dahil. `mariadb` bağlantısı da `mysql` gibi `READ COMMITTED` kullanır:
eksikti ve bütçe eşiği ile kilit sonrası okumalar (ADR 0005) buna dayanır.

### 8. PHP 8.3 ve 8.4

Denenen sunucuda varsayılan sürüm 8.3'tü; 8.4'ün uzantıları kapalıydı ve sürümü
değiştirmek 21 siteyi etkilerdi. Uygulama bu yüzden ikisinde de çalışır:

- Symfony paketleri 8.2 yerine 7.4'te (uzun süreli destek) tutulur; Composer
  sürümleri `platform.php` 8.3'e göre seçer.
- `XMLReader::fromStream` (8.4) yerine `XmlStreamWrapper`: aynı akış ve aynı bayt
  sınırı, tek kullanımlık adresle `XMLReader::open`'a verilir.
- PHPStan 8.3–8.4 aralığını denetler; CI testleri 8.3 + MariaDB 10.6'da da
  çalıştırır.

8.3'ün güvenlik desteği 2027 sonunda biter; o tarihten önce 8.4'e geçilmelidir.

### 9. Tablo türü her zaman InnoDB

Denenen sunucunun varsayılanı MyISAM'di. İlk kurulum 1000 baytlık dizin
sınırına takılıp durdu; takılmasaydı işlemler geri alınamaz ve satır kilitleri
çalışmazdı. Bağlantı ayarı türü açıkça yazar, `finance:hosting:check` her
tabloyu denetler.

## Değerlendirilen seçenekler

- **Cron'a görevleri tek tek yazmak:** zamanlama iki yerde dururdu; kilit ve
  izleme kaybolurdu.
- **`QUEUE_CONNECTION=sync`:** e-posta sunucusu yavaşsa istek beklerdi; hata
  yeniden denenmezdi.
- **Her şeyi `public_html` içine koyup `.htaccess` ile korumak:** kural
  okunmazsa `.env` internete açılır. `.htaccess` yalnızca ikinci kattır.

## Sonuçlar

- Docker kurulumunun davranışı değişmez.
- Deneme ortamı: Apache + PHP 8.4, `proc_open`, `exec` ve `symlink` kapalı,
  `/finans` altında HTTPS. Kurulum, zamanlayıcı, demo hesabı, 20'den fazla
  sayfa, fotoğraf rotası ve bakım modu bu ortamda denendi.
- Gerçek paylaşımlı sunucuda (Natro) yalnızca klasöre özel PHP sürümü denendi;
  uygulamanın kendisi henüz kurulmadı.
