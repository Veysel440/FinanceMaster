# 0023 — İşletim izleme, saklama süreleri ve tedarik zinciri

**Durum:** Kabul edildi

**Sonradan değişenler (2026-12-27):**

- `finance:record-health` ve `finance:refresh-insights` 45, `finance:ops:check` 10 dakika kilit tutar.
- Saklama tablosuna eklenenler: kapanan içgörü 400 gün, enflasyon bildirim kaydı 400 gün, elle eklenip kimsenin takip etmediği hisse 7 gün.

## Bağlam

Uygulama zamanlayıcıya ve kuyruğa dayanır: bütçe uyarısı teslimi her
dakika, tekrarlayan işlemler ve taksitler her gece, aylık özet ayın
birinde, yedek her gece. Denetimde şunlar çıktı:

- **Sessiz hata.** Zamanlanmış görev ya da kuyruk işi başarısız olunca
  yalnızca Laravel'in genel günlüğüne yazılıyordu; kimseye haber
  gitmiyordu. Zamanlayıcı kapsayıcısı tamamen durursa hiçbir iz kalmıyordu.
- **Uzun kilit.** `withoutOverlapping()` süre verilmeden 24 saatlik kilit
  alır. Çöken bir çalıştırma (bellek, yeniden başlatma) taksit ya da
  tekrarlayan işlem görevini bir gün durduruyordu.
- **Yedeğin tazeliği** yalnızca yedek komutu hata verirse görünüyordu;
  komutun hiç çalışmaması (zamanlayıcı durdu, ayar kapalı) fark edilmiyordu.
- **Aylık özet iki kez gidebiliyordu:** komut elle yeniden çalıştırılınca
  ya da iş yeniden denenince.
- **Saklama süresi yoktu:** bildirimler, başarısız işler, süresi dolmuş
  belirteçler süresiz birikiyordu (KVKK md. 4: "gerekli olan süre kadar").
- **CI ve imajlar:** eylemler ve taban imajlar değişebilir etiketlerle
  (`@v7`, `mysql:8.0`) alınıyordu; CI'da MySQL üretimden farklıydı (8.0 ↔
  8.4); `master`'daki bir çalıştırma yeni birleştirmeyle iptal edilip
  kırmızı kalabiliyordu; işlerde süre sınırı yoktu (varsayılan 6 saat).

## Karar

### İzleme

- **Görev sonucu.** `ScheduledTaskFailed` (istisna) ve sıfırdan farklı
  çıkış kodlu `ScheduledTaskFinished` / `ScheduledBackgroundTaskFinished`
  bir hatadır: `error_log`'a `SCHEDULED_TASK_FAILED` yazılır, yöneticiye
  (`OPS_ALERT_EMAIL`) e-posta gider. Başarılı bitiş görev başına "son
  başarı" zamanı bırakır.
- **Kuyruk işi.** `JobFailed`: `JOB_FAILED` günlüğe yazılır ve e-posta
  gider. **Hata iletisi yazılmaz**, yalnızca türü: SMTP hatası gibi
  iletiler alıcının adresini taşır.
- **Uyarı yorgunluğu.** Aynı konu (görev ya da iş adı) için saatte en çok
  bir e-posta; her olay yine günlüğe yazılır. E-posta kuyruğa atılmaz:
  sorun çoğu zaman kuyruğun kendisidir.
- **`finance:ops:check`.** Tek komutla sağlık:
  - **Gecikmiş görev:** her görevin cron ifadesinden, bekleme payı
    (`OPS_TASK_GRACE_MINUTES`, 15; uzun görevde kilit süresi) kadar önce
    başlamış olması gereken son çalıştırma hesaplanır. Ondan sonra başarı
    yoksa görev gecikmiştir. Zamanlayıcının tamamen durması da böyle
    görünür: bütün görevler gecikir. Denetim kendini
    saymaz: sorun bulunca başarısız biter, sayarsa sorun çözülse de
    hep başarısız kalır.
  - **Yeni kurulumda yanlış alarm yok:** izlemenin başladığı an kaydedilir;
    ondan önce gelmesi gereken çalıştırmalar (ör. geçen ayın özeti)
    sayılmaz. Önbellek silinince de aynısı olur.
  - Son 24 saatte başarısız kuyruk işi; 30 dakikadır bekleyen ya da son 7
    günde gönderilemeyen bütçe uyarısı; yedek açıksa yedeğin tazeliği.
  - Sorun varsa sıfırdan farklı çıkış kodu. Zamanlayıcı saatte bir
    `--alert` ile çalıştırır. Zamanlayıcının kendisinin durmasını
    yakalamak için dış izleme (sunucu cron'u ya da uptime servisi) aynı
    komutu çalıştırıp çıkış koduna bakmalıdır.
- **`finance:backup:check`.** Son tam ve boş olmayan yedek
  `BACKUP_MAX_AGE_HOURS` (26) saatten eskiyse hata. Yedek açıkken her
  sabah 09:00'da (Türkiye) `--alert` ile çalışır.

### Kilitler

Her `withoutOverlapping` süreyle verilir. Süre, bir sonraki
çalıştırmadan (en az 15 dakika) uzun olmaz: her dakikalık uyarı teslimi
5, saatlik görevler 30, günlük görevler 60, yedek 180 dakika. Test her
zamanlanmış görev için bunu cron ifadesinden denetler.

### Aylık özet bir kez

`monthly_summary_deliveries (user_id, month)` benzersizdir. İş, gönderimden
önce satırı `INSERT IGNORE` ile atomik olarak alır; alamazsa göndermez.
Gönderim hata verirse satır silinir ve iş yeniden denenebilir.

### Saklama süreleri

| Veri | Süre | Nasıl |
|------|------|-------|
| Okunmuş bildirim | 180 gün | `finance:prune` (her gece 03:00) |
| Okunmamış bildirim | 365 gün | `finance:prune` |
| Aylık özet defteri | 24 ay | `finance:prune` |
| Ödeme hatırlatma defteri | 90 gün | `finance:prune` (ADR 0024) |
| Olağandışı harcama uyarı kaydı | 180 gün | `finance:prune` (ADR 0026) |
| Düzenli işlem öneri kaydı (gizlenmemiş) | 365 gün | `finance:prune` (ADR 0027); gizlenen hesapla silinir |
| Başarısız kuyruk işi | 7 gün | `queue:prune-failed --hours=168`; hesap silinince adresini taşıyanlar hemen (ADR 0015) |
| Süresi dolmuş API belirteci | 1 gün | `sanctum:prune-expired --hours=24` |
| Şifre sıfırlama belirteci | süresi dolunca | `auth:clear-resets` |
| Idempotency anahtarı | 24 saat | `model:prune` (ADR 0004) |
| Demo hesabı | `DEMO_TTL_HOURS` | `finance:prune-demo-users` (ADR 0012) |
| API / kimlik / finans günlüğü | 14 / 30 / 90 gün | günlük dosya döndürme (`config/logging.php`) |
| Yedek | 7 gün, 4 hafta, 6 ay | `finance:backup` saklama kuralı (ADR 0016) |
| Finansal kayıt, denetim kaydı, SMS izi | hesap açık kaldıkça | hesap silinince hepsi (ADR 0015) |

SMS izleri (`sms_receipts`) aynı SMS'in iki kez kaydedilmesini engeller;
kısaltılırsa eski bir SMS yeniden paylaşıldığında ikinci kez kaydedilirdi.
İz, `APP_KEY`'den türetilen anahtarla HMAC'tir; metin saklanmaz (ADR 0021).

Silme 1000'lik parçalarla yapılır (önce kimlikler kilitsiz okunur, sonra
birincil anahtarla silinir): büyük tabloda uzun kilit tutulmaz.
`notifications` tablosuna `read_at` ve `created_at` dizinleri eklendi.
40.000 bildirimde 10.000'inin silinmesi ~1,6 sn ve 24 sorgu sürer.

### CI ve tedarik zinciri

- Eylemler commit SHA'sına, taban imajlar (`mysql`, `frankenphp`, `node`,
  `caddy`) özete (`@sha256:`) sabitlenir: etiket sonradan başka koda ya da
  imaja taşınsa da derleme değişmez. Dependabot (composer, npm,
  github-actions, docker, docker-compose) haftalık güncelleme önerir;
  küçük sürümler tek PR'da toplanır. MySQL için yalnızca yama önerilir:
  CI ve Docker üretimdeki 8.4'te kalır, sürüm yükseltme ayrı bir karardır.
- CI'da MySQL üretimle aynı (8.4). Yalnızca PR'da yeni push eskisini
  iptal eder; `master` çalıştırması sonuna kadar gider. Her işin süre
  sınırı vardır. CI haftada bir de çalışır: kod değişmese de yeni
  bağımlılık açıkları (`composer audit`, `npm audit`) görünür.
- Yerelde aynı denetimler: `composer check` ve
  `npm --prefix finance-master-frontend run check`. `composer hooks`
  commit öncesi kancayı açar: hazırlanan PHP dosyalarında Pint, ön yüz
  dosyalarında ESLint, `.env` dosyası eklenmişse ret.
- `CiHygieneTest` bu kuralları denetler; etiketle eklenen yeni eylem ya
  da imaj testi düşürür.

## Sonuçlar

- Bozulan görev ya da iş saatler içinde e-postayla bildirilir;
  zamanlayıcının durması dış izlemeyle bir saat içinde görünür.
- Çöken çalıştırma görevi en çok bir sonraki çalıştırmaya kadar durdurur.
- Bedeli: `OPS_ALERT_EMAIL` ve dış izleme kurulmalıdır; kurulmazsa
  sorunlar yalnızca `error_log`'da kalır. Sabitlenmiş sürümler Dependabot
  PR'larıyla elle birleştirilmelidir.

## Doğrulama

Korumalar tek tek bozularak testlerin düştüğü denetlendi (33 mutasyon).
Biri eşdeğerdir: `AccountEraser`'ın `monthly_summary_deliveries`
satırlarını açıkça silmesi kaldırılırsa sonuç değişmez, çünkü yabancı
anahtar `cascadeOnDelete` ile kullanıcı silinirken satırları da siler.
Açık silme, ileride anahtar değişse bile verinin kalmaması için durur.

## Kodda

- `app/Services/Ops/ScheduleMonitor.php`, `app/Services/Ops/OpsAlerter.php`,
  `app/Providers/AppServiceProvider.php::configureOperationsMonitoring`,
  `app/Console/Commands/Ops/CheckOperations.php`,
  `app/Console/Commands/Backup/CheckBackups.php`,
  `app/Services/Backup/BackupFreshness.php`,
  `app/Console/Commands/PruneData.php`, `app/Jobs/SendMonthlySummary.php`,
  `routes/console.php`, `config/ops.php`
- `.github/workflows/ci.yml`, `.github/dependabot.yml`, `.githooks/pre-commit`
- Testler: `tests/Feature/Console/OperationsTest.php` (görev ve iş
  hatası, uyarı sıklığı, gecikmiş görev, yeni kurulum, kilit süreleri,
  yedek tazeliği, aylık özetin tek gönderimi, saklama),
  `tests/Unit/CiHygieneTest.php`
