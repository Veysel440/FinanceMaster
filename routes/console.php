<?php

use App\Models\IdempotencyKey;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\Schedule;

// Laravel 11+ zamanlaması burada tanımlanır; app/Console/Kernel.php artık yüklenmez.
// Sunucuda tek cron satırı gerekir: * * * * * php artisan schedule:run
//
// Kilitler (withoutOverlapping) her zaman süreyle verilir: varsayılan 24
// saattir ve çöken bir çalıştırma görevi bir gün durdururdu. Süre, bir
// sonraki çalıştırmadan (en az 15 dakika) uzun olmaz (ADR 0023).
//
// Ayın ilk 7 günü yinelenir: zamanlayıcı ayın 1'inde duruyorsa özet kaybolmasın.
// (kullanıcı, ay) kaydı aynı özetin ikinci kez gitmesini önler.
Schedule::command('finance:send-monthly-summaries')
    ->cron('0 8 1-7 * *')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Outbox yedeği: istek sonrası gönderilemeyen bütçe uyarılarını yeniden dener.
Schedule::command('finance:deliver-budget-alerts')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

// Günlük görevler Türkiye saatiyle gece yarısından hemen sonra çalışır (ADR 0022).
// Tekrarlayan gelir/giderler; kaçan günler bir sonraki çalıştırmada yazılır.
Schedule::command('finance:generate-recurring')
    ->dailyAt('00:10')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Kredi kartı taksitleri düştükleri gün gider olarak yazılır (ADR 0018).
Schedule::command('finance:post-installments')
    ->dailyAt('00:15')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Kredi taksitleri günü gelince hesaptan düşer: anapara transfer, faiz gider (ADR 0043).
Schedule::command('finance:post-loans')
    ->dailyAt('00:20')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Başarısız kuyruk işleri yüklerinde e-posta adresi gibi kişisel veri taşır:
// 7 günden eskisi silinir (ADR 0007). Süresi dolmuş API belirteçleri de.
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily();
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();

// Süresi dolan idempotency anahtarları.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->hourly();

// Demo modunda açılan geçici hesaplar (config/demo.php) süresi dolunca silinir.
Schedule::command('finance:prune-demo-users')
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer();

// Hazır demo havuzu: ziyaretçi "demoyu dene"ye bastığında beklemesin.
// Küçük sunucuda bir hesabı hazırlamak dakikalar sürebilir: arka planda
// çalışır (diğer görevleri bekletmez), kilit en geç 15 dakikada düşer.
Schedule::command('finance:demo-pool')
    ->everyMinute()
    ->withoutOverlapping(15)
    ->runInBackground()
    ->onOneServer();

// Silme bekleme süresi (config/accounts.php) dolan hesaplar bütün verileriyle silinir.
Schedule::command('finance:delete-scheduled-accounts')
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer();

// Şifreli günlük yedek (config/backup.php). Kapalıyken yalnızca elle alınır.
// Yedek uzun sürebilir; kilit 3 saat sonra kendiliğinden düşer.
if (config('backup.enabled')) {
    Schedule::command('finance:backup')
        ->dailyAt((string) config('backup.time'))
        ->withoutOverlapping(180)
        ->onOneServer();

    // Yedek komutu hiç çalışmasa da fark edilsin: son tam yedek 26 saatten eskiyse uyarı.
    Schedule::command('finance:backup:check', ['--alert'])
        ->dailyAt('09:00')
        ->timezone(BusinessDate::timezone())
        ->onOneServer();
}

// Yaklaşan kart ödemeleri ve tekrarlayan giderler: günde bir özet (ADR 0024).
Schedule::command('finance:send-payment-reminders')
    ->dailyAt('08:30')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Olağandışı harcama: yeni giderler imleçle taranır (ADR 0026).
Schedule::command('finance:scan-spending')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

// Proje bütçesi: her eşik bir kez uyarır (ADR 0068).
Schedule::command('finance:check-project-budgets')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

// Düzenli ödemeden kural önerisi: yeni kayıtlarla düzenli hâle gelen seriler (ADR 0027).
Schedule::command('finance:suggest-recurring')
    ->dailyAt('09:00')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Kişisel enflasyon (ADR 0028): TÜİK her ayın 3'ünde 10:00'da açıklar; EVDS'den
// her gün çekilir (anahtar yoksa komut hiçbir şey yapmaz), bildirim ayda bir kez.
Schedule::command('finance:fetch-cpi')
    ->dailyAt('11:00')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('finance:notify-inflation')
    ->dailyAt('11:30')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Altın ve döviz fiyatları (ADR 0034). Kaynak her dakikanın 1-2. saniyesinde
// yenilenir; 5 saniye beklenmezse hep bir dakika önceki fiyat alınırdı.
Schedule::command('finance:fetch-rates', ['--wait=5'])
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

// Geçmiş ay sonlarının kuru (ADR 0036): eksik yoksa istek gitmez.
Schedule::command('finance:backfill-rates')
    ->hourlyAt(40)
    ->withoutOverlapping(30)
    ->onOneServer();

// BIST hisse listesi (ADR 0077): saatte bir bakar, haftada bir alır. Kaynağın istek
// sınırı yüzünden iki dakika sürer; arka planda, diğer görevleri bekletmez.
if (config('stocks.enabled')) {
    Schedule::command('finance:sync-stocks')
        ->hourlyAt(10)
        ->withoutOverlapping(30)
        ->runInBackground()
        ->onOneServer();
}

// Finansal sağlık (ADR 0061): kullanıcı başına ayda bir kayıt. Saatlik ve sınırlı:
// ayın ilk gününün yükü güne yayılır, kaydı olan kullanıcı atlanır.
Schedule::command('finance:record-health')
    ->hourlyAt(50)
    ->withoutOverlapping(45)
    ->onOneServer();

// Finansal içgörüler (ADR 0062): günde bir kez, saatlik ve sınırlı.
Schedule::command('finance:refresh-insights')
    ->hourlyAt(25)
    ->withoutOverlapping(45)
    ->onOneServer();

// Hedefe otomatik birikim: vadesi gelen planlar, ayda bir kez (ADR 0025).
Schedule::command('finance:run-goal-autosaves')
    ->dailyAt('06:00')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(60)
    ->onOneServer();

// Saklama süreleri (ADR 0023): eski bildirimler, aylık özet defteri,
// süresi dolmuş şifre sıfırlama belirteçleri.
Schedule::command('finance:prune')
    ->dailyAt('03:00')
    ->timezone(BusinessDate::timezone())
    ->withoutOverlapping(30)
    ->onOneServer();
Schedule::command('auth:clear-resets')->daily();

// Ayrıştırmadan (SIGKILL, bellek dolması) geride kalmış ham ekstre kopyaları
// (ADR 0031). Dosyalar sunucunun paylaşılan storage biriminde: her sunucu
// kendi dizinini temizler, bu yüzden onOneServer değil.
Schedule::command('finance:import:prune-temp')
    ->everyTenMinutes()
    ->withoutOverlapping(5);

// İşletim sağlığı: gecikmiş görev, başarısız iş, takılmış uyarı, eski yedek.
// Dış izleme de aynı komutu çalıştırıp çıkış koduna bakabilir.
Schedule::command('finance:ops:check', ['--alert'])
    ->hourly()
    ->withoutOverlapping(10)
    ->onOneServer();

// Sürekli kuyruk işçisi olmayan sunucu (ADR 0033): e-postalar ve uyarılar
// dakikada bir boşaltılır. Arka planda: diğer görevleri bekletmez. Bellek
// sınırı açık yazılır: aynı süreçte çalışırken önceki görevlerin kullandığı da
// sayılır; varsayılan 128 MB'ta işçi erken durup sahte uyarı üretirdi.
if (config('hosting.drain_queue')) {
    Schedule::command('queue:work', ['--stop-when-empty', '--max-time='.config('hosting.queue_seconds'), '--tries=3', '--backoff=60,600', '--sleep=1', '--memory=256'])
        ->everyMinute()
        ->withoutOverlapping(5)
        ->runInBackground()
        ->onOneServer();
}
