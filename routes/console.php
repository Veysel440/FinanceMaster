<?php

use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\Schedule;

// Laravel 11+ zamanlaması burada tanımlanır; app/Console/Kernel.php artık yüklenmez.
// Sunucuda tek cron satırı gerekir: * * * * * php artisan schedule:run
Schedule::command('finance:send-monthly-summaries')
    ->monthlyOn(1, '08:00')
    ->withoutOverlapping()
    ->onOneServer();

// Outbox yedeği: istek sonrası gönderilemeyen bütçe uyarılarını yeniden dener.
Schedule::command('finance:deliver-budget-alerts')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Tekrarlayan gelir/giderler; kaçan günler bir sonraki çalıştırmada yazılır.
Schedule::command('finance:generate-recurring')
    ->dailyAt('00:10')
    ->withoutOverlapping()
    ->onOneServer();

// Kredi kartı taksitleri düştükleri gün gider olarak yazılır (ADR 0018).
Schedule::command('finance:post-installments')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->onOneServer();

// Süresi dolan idempotency anahtarları.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->hourly();

// Demo modunda açılan geçici hesaplar (config/demo.php) süresi dolunca silinir.
Schedule::command('finance:prune-demo-users')
    ->hourly()
    ->withoutOverlapping()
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
    ->withoutOverlapping()
    ->onOneServer();

// Şifreli günlük yedek (config/backup.php). Kapalıyken yalnızca elle alınır.
// Yedek uzun sürebilir; kilit 3 saat sonra kendiliğinden düşer.
if (config('backup.enabled')) {
    Schedule::command('finance:backup')
        ->dailyAt((string) config('backup.time'))
        ->withoutOverlapping(180)
        ->onOneServer();
}
