<?php

namespace App\Services\Hosting;

use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Contracts\Console\Kernel;
use LogicException;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Ayrı süreç yerine bu süreçte çalışan Artisan görevi (ADR 0033).
 *
 * Yalnızca çalıştırma adımı değişir: kilit, tek sunucu, zaman dilimi, çıkış
 * kodu ve başarısızlık bildirimi Laravel'in Event sınıfından aynen gelir.
 * Komut satırı da aynı kaldığı için kilit adları ve "son başarı" kayıtları
 * iki çalışma biçimi arasında ortaktır.
 */
class InlineEvent extends Event
{
    /** Arka planda istenmişti: burada ön planda, ama ötekilerden sonra çalışır. */
    public bool $deferred = false;

    public function runInBackground()
    {
        $this->deferred = true;

        return $this;
    }

    protected function execute($container)
    {
        $prefix = Application::formatCommandString('');
        $command = (string) $this->command;
        if (! str_starts_with($command, $prefix)) {
            // Kabuk komutu alt süreçsiz çalışamaz; sessizce atlanmasın.
            throw new LogicException('Bu sunucuda yalnızca Artisan görevleri çalıştırılabilir.');
        }

        return $container->make(Kernel::class)->call(substr($command, strlen($prefix)), [], new NullOutput);
    }
}
