# 0016 — Docker ile tek kaynaklı dağıtım ve şifreli otomatik yedekleme

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- Varsayılan arayüz Blade'dir ve `app` içindedir; `compose.yaml` dört hizmet kurar: `app`, `worker`, `scheduler`, `mysql` ([ADR 0044](0044-docker-blade-arayuzu.md)).
- Aşağıda `web` hizmetiyle ilgili yazılanlar yalnızca `compose.next.yaml` eklenince geçerlidir.

## Bağlam

Uygulama iki parçadan oluşur: Laravel API ve Next.js ön yüzü. Kimlik
doğrulama Sanctum çerezine dayanır (ADR 0007). Ön yüz ile API farklı
kaynaklardan (origin) sunulursa CORS, `SANCTUM_STATEFUL_DOMAINS` ve çerez
alanı ayarlarının hepsi doğru olmalıdır. Biri yanlış olursa ya giriş
çalışmaz ya da gereğinden geniş bir güven tanımlanır.

Finansal kayıtlar kullanıcının tek kopyasıdır. Bu nedenle yedek şart, ama
yedek dosyası saldırgan için de en değerli varlıktır:

- veritabanının tamamı tek dosyada durur;
- çoğu zaman sunucudan başka bir yere (nesne deposu, başka bir makine)
  kopyalanır;
- sunucudaki erişim denetimlerinin hiçbiri artık onu korumaz.

Bir de, alınıp hiç geri yüklenmemiş bir yedeğin çalışıp çalışmadığı
bilinemez. Yarım kalmış bir döküm de, bozulmuş bir dosya da ancak geri
yükleme gününde fark edilir.

## Karar

### 1. Docker: tek kaynak, tek giriş noktası

`compose.yaml` beş hizmet tanımlar:

| Hizmet | Görev |
|--------|-------|
| `app` | FrankenPHP (Caddy + PHP). Dışarıya açılan tek bağlantı noktası; açılışta göçleri çalıştırır |
| `worker` | `queue:work` (e-postalar, bütçe uyarıları) |
| `scheduler` | `schedule:work` (yedek dâhil bütün zamanlanmış işler) |
| `web` | Next.js `standalone` sunucusu; yalnızca iç ağda |
| `mysql` | MySQL 8.4; yalnızca iç ağda |

Caddy istekleri yola göre ayırır:

- `/api/*`, `/sanctum/*`, `/up` → PHP;
- `/storage/*` → yalnızca dosya sunucusu. PHP burada **çalışmaz**:
  yüklenen bir `.php` dosyası metin olarak döner. Ayrıca `nosniff` ve
  `Content-Security-Policy: sandbox` eklenir;
- geri kalan her şey → `web:3000`.

Tarayıcı açısından ön yüz ve API aynı kaynaktır. CORS'a gerek kalmaz,
çerez yalnızca o kaynağa gider. Ön yüz imajı `NEXT_PUBLIC_API_ORIGIN=""`
ile, yani göreli adreslerle derlenir.

İmaj sertleştirmesi:

- **kök olmayan kullanıcı.** Süreçler `app` (uid 1000) olarak çalışır.
  Kod salt okunurdur, yalnızca `storage`, `bootstrap/cache` ve yedek
  klasörü yazılabilir. FrankenPHP'nin düşük port yetkisi (`setcap`)
  kaldırılır, `no-new-privileges` açıktır;
- **yazılım bilgisi sızmaz.** `Server` ve `X-Powered-By` başlıkları
  gönderilmez (Caddy, PHP `expose_php`, Next.js `poweredByHeader`);
- **güvensiz açılış reddedilir.** Giriş betiği `APP_KEY` ya da veritabanı
  parolası yoksa, ya da üretimde `APP_DEBUG=true` ise başlamaz. Ayarlar
  önbelleğe alınır (`config:cache`, `route:cache`, `event:cache`);
- **MySQL kök parolası rastgele üretilir**, kök hesabı yalnızca
  `localhost`'tan bağlanabilir. Uygulama kendi kullanıcısıyla bağlanır;
- **gizli bilgiler imaja girmez.** Ayarlar `.env.docker` dosyasından
  gelir; bu dosya ve bütün `.env*` dosyaları `.dockerignore` ve
  `.gitignore` ile dışarıda tutulur. Şablon: `.env.docker.example`.

Uygulama bir ters vekilin (yük dengeleyici, TLS sonlandırıcı) arkasında
çalıştığında gerçek istemci IP'si `X-Forwarded-For` başlığındadır.
`TRUSTED_PROXIES` yalnızca belirtilen adreslerden gelen başlıklara güvenir.
Boş bırakılırsa başlıklar yok sayılır. Aksi hâlde herkes sahte bir IP
yazarak hız sınırlarını atlatabilir ve denetim kaydına yanlış IP
yazdırabilirdi.

### 2. Yedek: açık anahtarla şifreleme

```
mysqldump ─► gzip ─► şifrele ─► database.sql.gz.fmbk
tar       ─► gzip ─► şifrele ─► files.tar.gz.fmbk     (profil fotoğrafları)
                                manifest.json + manifest.sig
```

- **Sunucuda yalnızca açık anahtar durur.** `finance:backup:keygen` bir
  X25519 anahtar çifti üretir. Açık anahtar `BACKUP_PUBLIC_KEY` olarak
  ayarlanır; gizli anahtar 0600 izinli bir dosyaya yazılır ve sunucudan
  **ayrı** saklanır (parola yöneticisi, çevrim dışı ortam). Sunucuyu ele
  geçiren biri yeni yedek alabilir, ama eski yedekleri açamaz. Yedek
  deposunu ele geçiren biri de hiçbirini açamaz.
- **Şifreleme libsodium ile yapılır**, kendi kriptografimizi yazmayız:
  - her dosya için rastgele bir anahtar üretilir, `crypto_box_seal` ile
    açık anahtara mühürlenir;
  - veri `secretstream_xchacha20poly1305` ile 64 KiB'lık parçalar hâlinde
    şifrelenir;
  - dosya başlığı (sihirli sözcük, sürüm, anahtar kimliği) her parçaya
    ek veri olarak bağlanır;
  - son parça `FINAL` etiketi taşır.

  Bu sayede çözme sırasında şu durumların hepsi hata verir: değiştirilmiş
  bayt, yer değiştirmiş ya da eksik parça, kesilmiş dosya, sona eklenmiş
  veri, başka bir dosyanın başlığı.
- **Akışla çalışır.** Döküm hiçbir aşamada belleğe ya da diske düz metin
  olarak yazılmaz. Geçici dosyalar yalnızca şifreli parçalardır.
- **Komutlar kabuk kullanmadan çalışır.** `proc_open` dizi argümanla
  çağrılır. Veritabanı parolası komut satırına yazılmaz, çünkü süreç
  listesinde görünürdü. Parola 0600 izinli, değerleri kaçışlanmış ve iş
  bitince silinen bir seçenek dosyasıyla verilir.
- **Bütünlük denetlenir.**
  - Dökümün sonunda `-- Dump completed` satırı aranır; yoksa yedek
    yarım sayılır ve silinir.
  - Manifest her parçanın SHA-256 özetini, boyutunu ve tablo başına satır
    sayısını içerir. `APP_KEY`'den türetilen ayrı bir anahtarla HMAC ile
    imzalanır.
  - Manifest en son yazılır: manifesti olmayan klasör "tamamlanmamış"
    sayılır ve 6 saat sonra temizlenir.
- **Saklama dede–baba–oğul düzenindedir.** Varsayılan: son 7 gün, 4 hafta,
  6 ay (`BACKUP_KEEP_*`). En yeni yedek her zaman korunur.
- **Zamanlama** varsayılan olarak her gün 03:30 (UTC) çalışır:
  `withoutOverlapping` ve `onOneServer` ile. Yedek başarısız olursa
  `BACKUP_ALERT_EMAIL` adresine kuyruğa alınmadan e-posta gider, çünkü
  sorun kuyruğun kendisi olabilir. Hata günlüğe de yazılır.

### 3. Geri yükleme ve prova

`finance:backup:restore` gizli anahtar dosyasını `--key-file` ile alır.
Yükleme sırası şöyledir:

1. Manifest imzası, parça özetleri ve boyutları denetlenir.
2. Her parça **önce baştan sona çözülür**, yazmadan doğrulanır.
   Bozuk bir yedek canlı veritabanına yarım yüklenmez.
3. Canlı veritabanına yüklemeden önce:
   - onay istenir (etkileşimsiz ortamda `--force` gerekir);
   - **güvenlik yedeği** alınır;
   - eski dosya klasörü silinmez, `public.before-restore-<zaman>` olarak
     kenara alınır.
4. Hedef veritabanındaki tablolar silinip döküm yüklenir. Sonra tablo
   satır sayıları manifestle karşılaştırılır; fark "FARKLI" olarak
   gösterilir.

Prova canlı veriye dokunmaz:
`--database=<db>_restore_check` yedeği ayrı bir veritabanına yükler. Docker
kurulumu bu veritabanını ve yetkisini ilk açılışta hazırlar. Tar arşivi
geri açılırken şunlar reddedilir: beklenen klasör dışında öğe, sembolik
bağ, aygıt dosyası. Kötü niyetli bir arşiv `../.env` yazamaz.

`--verify-only` hiçbir şey yüklemeden yalnızca doğrular. CI her PR'da
Docker yığınını kurar ve şu adımları gerçekten çalıştırır: yedek alma,
doğrulama, prova veritabanına yükleme, sayıların aynı olduğunu denetleme.

## Sonuçlar

**Olumlu**

- Tek komutla (`docker compose up -d`) bütün yığın kalkar. Aynı kaynak
  sayesinde CORS ve çerez alanı yanlış ayarlanamaz.
- Sunucu ya da yedek deposu sızsa bile yedekler okunamaz. Değiştirilmiş
  ya da yarım yedek fark edilir.
- Geri yükleme düzenli denendiği için gerçekten çalıştığı bilinir.

**Olumsuz ve açık riskler**

- **Gizli anahtar kaybedilirse yedekler açılamaz.** Kurtarma yolu yoktur.
  Bu bilinçli bir seçimdir; anahtarın en az iki ayrı yerde saklanması
  işletmecinin sorumluluğundadır.
- **Manifest şifreli değildir.** Tablo adlarını, satır sayılarını,
  boyutları ve zamanı açık gösterir (ör. kaç kullanıcı var). İçerik
  açığa çıkmaz. Sayılar, anahtar olmadan doğrulama yapılabilsin diye
  açıktır.
- **Manifest imzası `APP_KEY`'e bağlıdır.** Anahtar döndürülürse eskisi
  `APP_PREVIOUS_KEYS` içinde tutulmalıdır. Aksi hâlde eski yedekler ancak
  `--allow-unsigned` ile yüklenir; parça şifrelemesi yine de bütünlüğü
  korur.
- **Silinen hesaplar yedeklerde kalır.** Saklama süresi en fazla 6 aydır.
  Eski bir yedek canlıya yüklenirse, o tarihten sonra silinmiş hesaplar
  geri gelir ve yeniden silinmeleri gerekir (bkz. tehdit modeli, açık
  risk 6).
- **Yedekler varsayılan olarak aynı makinededir** (`backups` birimi). Disk
  kaybına karşı klasörün başka bir yere kopyalanması gerekir. Dosyalar
  şifreli olduğu için güvenilmeyen bir depoya da konabilir.
- **Yedekleme yalnızca MySQL/MariaDB'yi destekler.**
- **Docker'da TLS yoktur.** Kurulum TLS'i önündeki ters vekile bırakır;
  `TRUSTED_PROXIES` bu vekile göre ayarlanmalıdır.
