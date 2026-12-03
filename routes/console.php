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

// Süresi dolan idempotency anahtarları.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->hourly();
