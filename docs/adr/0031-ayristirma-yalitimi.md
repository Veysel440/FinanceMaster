# 0031. Ekstre ayrıştırma yalıtımı, eşzamanlılık ve geçici dosyalar

- Durum: Kabul edildi
- Tarih: 2026-12-11

## Bağlam

Ekstre önizlemesi (`POST /imports/preview`) kullanıcının yüklediği dosyayı
web süreci içinde ayrıştırıyordu. Aralık 2026'da PDF ayrıştırıcıda
(`smalot/pdfparser` ≤ 2.14.0, GHSA-2fjp-6r8q-fg35) 946 baytlık bir dosyanın
süreci yakalanamayan bir bellek hatasıyla düşürebildiği görüldü. Kütüphane
2.15.0'a yükseltilerek kapatıldı (Paket 1); ama üçüncü taraf bir
ayrıştırıcıda benzer bir hatanın yeniden çıkması yine web sürecini
düşürürdü. Ayrıca:

- Kullanıcı başına hız sınırı vardı, tüm kullanıcıları kapsayan bir
  ayrıştırma sınırı yoktu: aynı anda gelen dosyalar 1 GB'lık sunucunun
  belleğini birlikte zorlayabilirdi.
- Excel'in ham kopyası sistem geçici dizinine yazılıyordu. Süreç SIGKILL ya
  da bellek dolmasıyla ölürse ne `finally` ne kapanış işlevi çalışır; dosya
  kalırdı ve onu silen bir şey yoktu.

## Karar

### PDF ayrı bir PHP sürecinde

`SandboxedPdfExtractor`, `bin/pdf-extract.php` betiğini `proc_open` ile,
kabuksuz çalıştırır (`IsolatedPhp`):

- Betik Laravel'i başlatmaz; yalnızca Composer'ın otomatik yükleyicisini ve
  ayrıştırıcı sınıflarını kullanır.
- Dosya baytları stdin'den gider. stdin, stdout ve stderr boru değil,
  `import-tmp` altındaki 0600 izinli geçici dosyalardır ve süreç nasıl
  biterse bitsin silinir. Çağıran dosya boyutunu 2 ms'de bir izler; sınır
  aşılınca süreci öldürür ve dosyadan en fazla sınır kadar okur. Böylece
  çağıranın belleği yapı gereği sınırlıdır. İlk sürüm Symfony Process
  kullanıyordu; onun boru okuma döngüsü, sürekli tam parça gelirken
  döngüden çıkmadığı için hızlı yazan bir süreçte tek çağrıda yüzlerce MB
  biriktirdi (CI'da 512 MB sınırına çarptı). Komut satırı sabittir ve
  kabuk kullanılmaz; kullanıcı verisi hiçbir zaman komutun ya da
  argümanların parçası olmaz.
- Ortam boşaltılır: `getenv()`, `$_ENV` ve `$_SERVER`'daki her değişken
  kaldırılır, yalnızca `PATH`, `LANG`, `TZ` ve geçici dizin değişkenleri
  kalır. `DB_PASSWORD`, `APP_KEY` ve diğer gizli değerler alt sürece geçmez.
- `open_basedir` yalnızca betiğin dizinini, `vendor` ve `app` dizinlerini
  açar (`.env` ve `storage` kapalı). `exec`, `proc_open`, `shell_exec`,
  `popen` gibi işlevler kapatılır; `allow_url_fopen` kapalıdır.
- Sınırlar: `memory_limit` 128 MB, gerçek geçen süre 20 sn (aşılınca
  SIGKILL), çıktı 8 MB (aşılınca SIGKILL; betik de sınırı aşan çıktıyı
  hiç yazmaz).
- Alt süreç ne olursa olsun (bellek, sonsuz özyineleme, sinyal, bozuk
  çıktı) çağıran süreç çalışmayı sürdürür. Kullanıcı 422 alır; günlüğe
  yalnızca neden, çıkış kodu, sinyal ve süre yazılır (`PDF_WORKER_FAILED`).
  Dosya içeriği, alt sürecin çıktısı ve hata metni yazılmaz.
- Alt sürecin çıktısı güvenilmez veri sayılır: JSON derinliği, tablo
  biçimi, satır, sütun ve hücre sınırları, özet tipleri tek tek doğrulanır;
  uymayan çıktı 422 olur.

Sonuç ve API sözleşmesi değişmez: sentetik dosyalarda süreç içi ve alt
süreç sonuçları birebir aynıdır (testli).

Windows'ta (yalnızca geliştirme) proje yolu ASCII dışı karakter içeriyorsa
`open_basedir` uygulanamaz: PHP `-d` değerini ANSI kod sayfasına çevirir ve
yolu bozar. O durumda yalnızca bu sınır atlanır; üretim Linux'tur ve testler
Linux CI'da bu sınırı ayrıca doğrular.

### Excel ve CSV süreç içinde kalır

Excel ve CSV okuyucuları bu projenin kendi kodudur; her parça, satır, sütun
ve hücre bayt bütçesiyle okunur. Sınırların içindeki en kötü dosyalar
ölçüldü: 199 bin paylaşılan dizeli Excel (açılmış 16 MB) 0,6–0,7 sn ve
+27 MB, 2 MB'lık 2000×49 CSV 60 ms ve +10 MB. Bellek sınırın altında ve
sabit; süre sınırlı. Her dosyada alt süreç başlatmak istek başına ~30 ms
CPU ekler ve yalnızca kendi kodumuzu yalıtırdı; CSV ve Excel'de bu maliyet
alınmadı.

### Tüm kullanıcılar için eşzamanlılık kotası

`ParseSlots` her ayrıştırmayı N yuvadan birinde çalıştırır (varsayılan 2,
`IMPORT_PARSE_CONCURRENCY`). Her yuva `storage/framework/import-slots`
altındaki bir dosyadır; yuva, dosya üzerinde `flock(LOCK_EX | LOCK_NB)`
alınarak tutulur.

- `flock` atomiktir ve süreçler arasında geçerlidir. Kilit açık dosya
  tanımına bağlı olduğu için aynı süreçteki FrankenPHP iş parçacıkları da
  birbirini görür.
- Kilidi tutan süreç nasıl biterse bitsin (istisna, süre aşımı, bellek
  dolması, SIGKILL) işletim sistemi dosyayı kapatır ve kilit kendiliğinden
  düşer. Yuva kalıcı olarak takılmaz; temizlik görevi gerekmez.
- Boş yuva yoksa istek en fazla 3 sn bekler, sonra 503 ve `Retry-After: 5`
  döner. Kullanıcının hatası olmadığı için 429 değil 503.
- Kullanıcı başına hız sınırları (`throttle:30,1`) değişmedi.
- Redis ya da yeni bir servis gerekmez. Kapsam tek sunucudur; birden fazla
  uygulama sunucusuna geçilirse paylaşılan bir kilit gerekir.

Varsayılan 2'nin gerekçesi aşağıdaki ölçümdedir.

### Geçici dosyalar

- Excel'in ham kopyası `storage/framework/import-tmp` altında tutulur. Bu
  dizini uygulama ve zamanlayıcı kapsayıcıları paylaşır; temizlik görevi
  aynı dosyaları görür.
- Dizin 0700, dosyalar 0600'dür. Dizin sembolik bağsa ya da başka bir
  kullanıcıya aitse kullanılmaz; başkasına açılmış kendi dizinimiz
  daraltılır.
- Dosya yazıldıktan sonra üzerinde paylaşımlı `flock` tutulur. Ayrıştırma
  bitince (ya da ölümcül hatada kapanış işleviyle) silinir.
- `finance:import:prune-temp` görevi 10 dakikada bir çalışır. Yalnızca 10
  dakikadan eski ve özel kilit alınabilen (yani hiçbir sürecin tutmadığı)
  dosyaları siler; etkin ayrıştırmanın dosyasına dokunmaz. SIGKILL ve bellek
  dolmasından geride kalanı bu görev alır.

## Ölçüm

Linux/Docker'da önceki (master 231ce07) ve sonraki imaj karşılaştırıldı.
Uygulama 2 çekirdeğe sabitlendi (e2-micro), MySQL küçük ayarlarla ayrı
çekirdeklerde. Her dosya ve eşzamanlılık düzeyi için 100 ön izleme isteği
gönderildi. Aynı anda her 100 ms'de bir `GET /api/v1/accounts` atıldı
("normal API"). Bellek, kapsayıcının cgroup `memory.current` tepesidir.
CPU, ölçüm penceresindeki çekirdek kullanımıdır. Tek koşu yapıldı; aynı
kodun iki koşusu arasında p50 ±%30'a kadar oynayabiliyor.

Alt süreç maliyeti (kapsayıcı içinde, ortanca): boş `php` süreci 15 ms;
betiğin açılışı ve otomatik yükleyici 26 ms; 300 satırlık PDF süreç içinde
24 ms, alt süreçte 56–58 ms (+~33 ms).

| Dosya | Eşz. | Önce p50 / p95 | Sonra (kota 2) p50 / p95 | Önce / sonra istek/sn |
|---|---|---|---|---|
| PDF 300 satır | 1 | 98 / 117 ms | 131 / 154 ms | 9,1 / 7,3 |
| PDF 300 satır | 8 | 249 / 309 ms | 381 / 477 ms | 29,7 / 19,4 |
| PDF 2000 satır | 1 | 264 / 286 ms | 280 / 309 ms | 3,7 / 3,5 |
| PDF 2000 satır | 8 | 1050 / 1291 ms | 1171 / 1240 ms | 7,2 / 6,7 |
| PDF sınırda (sıkıştırılmış, 422) | 4 | 518 / 610 ms | 525 / 728 ms | 7,5 / 7,1 |
| Excel 2000 satır | 8 | 581 / 715 ms | 481 / 580 ms | 13,2 / 15,5 |
| Excel en kötü | 8 | 4291 / 4808 ms | 3318 / 4088 ms | 1,9 / 2,4 |
| CSV en kötü (2 MB) | 8 | 634 / 803 ms | 573 / 675 ms | 12,0 / 13,7 |

- Hata oranı: önce 0, sonra (kota 2) 0. Yük altında `PDF_WORKER_FAILED`
  hiç yazılmadı.
- Kapsayıcı bellek tepesi: önce 233 MB (sınırdaki PDF, 4 eşzamanlı), sonra
  188 MB. Aynı PDF'te 233 → 124 MB: ayrıştırıcının belleği alt süreçle
  birlikte geri verilir, web sürecinde birikmez.
- Excel ve CSV değişmedi; farklar ölçüm gürültüsü içinde.
- Küçük PDF'te bedel görünür: tek istekte +33 ms; 8 eşzamanlıda işlem hacmi
  %35 düşer (2 çekirdek CPU ile doymuş; her PDF bir süreç açılışı daha
  öder). Büyük PDF'te fark %5–10.

Kota düzeyi (son imaj, 8 eşzamanlı istek):

| Kota | PDF 2000 istek/sn | PDF 2000 p95 | Excel en kötü 503 | Bellek tepesi | Normal API p50 (PDF 2000) |
|---|---|---|---|---|---|
| 1 | 4,2 | 3123 ms | %13 | 183 MB | 1139 ms |
| 2 | 6,7 | 1240 ms | 0 | 188 MB | 838 ms |
| 8 | 6,8 | 1274 ms | 0 | 191 MB | 674 ms |

2 vCPU'da kota 2, kota 8 ile aynı işlem hacmini verir. Kota 1 hacmi
düşürür, 503 üretir ve normal API'yi hızlandırmaz. Varsayılan 2 bu yüzden
seçildi: en kötü durumda iki alt süreç × 128 MB, 1 GB'lık sunucuda MySQL ve
web süreciyle birlikte sığar. Kota 8'de kuramsal tavan 1 GB'ı aşar.

Yukarıdaki tablolar alt sürecin çıktısını borudan okuyan ilk sürüme
aittir. Dosya tabanlı girdi/çıktıya geçince (bkz. Karar) iki sürüm aynı
anda, iki tur dönüşümlü ölçüldü (kota 2; her turda sıra değişti):

| Dosya | Eşz. | Boru p50 (tur 1 / 2) | Dosya p50 (tur 1 / 2) | Boru / dosya istek/sn |
|---|---|---|---|---|
| PDF 300 satır | 1 | 146 / 138 ms | 148 / 146 ms | 6,4–6,9 / 6,4–6,5 |
| PDF 300 satır | 8 | 457 / 424 ms | 474 / 418 ms | 16,6–17,1 / 15,8–17,6 |
| PDF 2000 satır | 1 | 310 / 321 ms | 311 / 315 ms | 3,1 / 3,0 |
| PDF 2000 satır | 8 | 1305 / 1287 ms | 1230 / 1238 ms | 5,9–6,0 / 6,2–6,3 |

Fark, aynı sürümün iki turu arasındaki oynamadan küçüktür; hata oranı ve
`PDF_WORKER_FAILED` her ikisinde 0. Bu koşuda makine daha yüklüydü, bu
yüzden mutlak sayılar ilk tablodan yüksektir; karşılaştırma yalnızca aynı
koşunun içinde anlamlıdır.

Normal API gecikmesi yoğun ayrıştırmada her sürümde artar: 8 eşzamanlı
en kötü Excel'de p50 ~2 sn. Darboğaz CPU'dur ve ayrıştırma dışındaki işler
(yükleme, satır işaretleme, JSON) de CPU harcar. Kullanıcı başına hız sınırı
(`throttle:30,1`) tek bir kullanıcının bunu yapmasını engeller; birden çok
kullanıcının aynı anda yüklemesi bu sunucu boyutunun sınırıdır.

## Kapanış denetimi (Paket 2 öncesi)

Yalıtım dokuz soruyla yeniden denetlendi; ikisi gerçek açık çıktı:

- **Devralınan dosya tanıtıcıları.** PHP, `proc_open` ile başlattığı sürece
  çağıranın açık tanıtıcılarını (veritabanı soketi, kota kilidi, açık
  dosyalar) kapatmadan geçirir; alt süreç bunları `php://fd/N` ile açabiliyor
  ve `open_basedir` bunu engellemiyordu. Kullanılması için ayrıştırıcıda kod
  çalıştırma gerekir; yalıtımın amacı tam da o durumu sınırlamaktır.
  Düzeltme: çağıran Linux'ta açık her tanıtıcı numarasını alt süreçte
  `/dev/null`'a bağlar; `bin/worker-guard.php` `php://` sarmalayıcısını
  kaldırır ve `stream_wrapper_restore` kapalıdır.
- **Çağıran ölünce sınırsız çıktı.** Çıktı sınırını çağıran uyguluyordu;
  çağıran SIGKILL ile ölürse alt süreç çıktı dosyasını sınırsız büyütebiliyordu
  (CPU ve uyku sınırını PHP'nin `max_execution_time`'ı zaten uyguluyordu).
  Düzeltme: `worker-guard.php` her alt süreçte, betikten önce çekirdek
  sınırları koyar: dosya boyutu (`RLIMIT_FSIZE`, çıktı sınırı + 1), CPU
  (`RLIMIT_CPU`, süre + 1 sn) ve gerçek süre alarmı (süre + 2 sn).

Diğer sorular:

- Çağıran ölünce kota yuvası, sahipsiz alt süreç bitmeden boşalır. Alt süreç
  en fazla süre + 2 sn yaşar (yukarıdaki alarm); bu kısa pencere kabul edildi.
- Geçici dosya temizliği etkin alt sürecin dosyasını silmez: alt süreç en çok
  süre + 2 sn yaşar, temizlik 10 dakikadan eski dosyaları siler; Linux'ta
  dosyalar ayrıca paylaşımlı kilitle tutulur.
- `open_basedir` istenmiş ama uygulanmamışsa `worker-guard.php` hiçbir şey
  yapmadan 70 koduyla çıkar (sonuç: okunamadı, 422).
- Ön yüz 503'te bir kez, `Retry-After` kadar bekleyip önizlemeyi
  kendiliğinden yeniden dener; başlık CORS ile okunabilir kılındı.
- Bu tam bir işletim sistemi kum havuzu değildir: ad alanı, seccomp ya da
  ayrı kullanıcı yoktur; alt süreç uygulamayla aynı kullanıcıdır.

Testler: `tests/Feature/Api/WorkerContainmentTest.php` (Linux'ta çalışır;
eski kodda tanıtıcı ve sahipsiz çıktı testleri düşer).

## Sonuçlar

- Ayrıştırıcıda yeni bir bellek ya da özyineleme hatası artık yalnızca alt
  süreci öldürür.
- PDF başına alt süreç maliyeti eklenir (~33 ms CPU; küçük PDF'te yoğun
  yükte işlem hacmi %35 düşer).
- Yoğunlukta bazı istekler 503 alır ve istemci yeniden dener. Kota,
  belleğin taşmasını ve diğer API isteklerinin yavaşlamasını önler.
- Çıktı sınırı aşıldığında diske, bir denetim aralığında (2 ms)
  yazılabilecek kadar fazlası düşer; çağıranın belleğine düşmez. Aynı yol
  Windows'ta da çalışır.
