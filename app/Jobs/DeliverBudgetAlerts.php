<?php

namespace App\Jobs;

use App\Services\BudgetAlertRelay;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Gider commit edildikten sonra yeni bütçe uyarılarını gönderir (ADR 0005).
 * E-posta gönderimi isteği bekletmesin diye kuyrukta çalışır; gönderim
 * hatası BudgetAlertRelay içinde yakalanır ve uyarı pending kalır.
 * Yeniden deneme kuyruğun değil outbox'ın işidir: iş bir kez denenir,
 * kalan her şeyi dakikalık zamanlanmış görev toplar.
 */
class DeliverBudgetAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** @param  list<int>  $ids */
    public function __construct(public array $ids) {}

    public function handle(BudgetAlertRelay $relay): void
    {
        $relay->deliver($this->ids);
    }
}
