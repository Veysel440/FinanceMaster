<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Finansal işlemleri ayrı PHP süreçlerinde yarıştırır: ikinci bir bağlantı
 * (peer) düğümdeki satırı kilitler, süreçler kilitte bekleyince bırakır.
 */
trait RacesProcesses
{
    private function openPeer(): void
    {
        config(['database.connections.mysql_peer' => config('database.connections.mysql')]);
    }

    private function closePeer(): void
    {
        DB::purge('mysql_peer');
    }

    private function peer(): Connection
    {
        return DB::connection('mysql_peer');
    }

    /**
     * `$lock` sorgusunu öbür bağlantıda tutar, işlemleri ayrı süreçlerde başlatır,
     * hepsi kilitte bekleyince bırakır ve sonuçları başlatma sırasıyla döner.
     *
     * @param  list<array{0: string, 1: array<string, mixed>}>  $ops
     * @return list<array<string, mixed>>
     */
    private function race(string $lock, array $ops): array
    {
        $peer = $this->peer();
        $peer->beginTransaction();
        try {
            $peer->select($lock);
            $processes = [];
            foreach ($ops as $i => [$op, $args]) {
                $processes[] = $this->start($op, $args);
                // Sırayla kilide girsinler: her biri beklemeye geçmeden sonrakini başlatma.
                $this->waitForLockWaits($i + 1, $processes);
            }
        } finally {
            $peer->commit();
        }

        return array_map(fn (Process $p) => $this->finish($p), $processes);
    }

    /** @param  array<string, mixed>  $args */
    private function start(string $op, array $args): Process
    {
        $database = (string) DB::connection()->getDatabaseName();
        // PHPUnit'in <env> değerleri alt sürece kendiliğinden geçmez: test
        // ortamı açıkça verilir, betik de yalnızca bu veritabanında çalışır.
        $process = new Process(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'extension=sodium', __DIR__.'/finance-op.php', $op, json_encode($args, JSON_THROW_ON_ERROR)],
            env: [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'FM_TEST_DATABASE' => $database,
                'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array',
                'PULSE_ENABLED' => 'false', 'TELESCOPE_ENABLED' => 'false',
            ],
        );
        $process->setTimeout(60);
        $process->start();

        return $process;
    }

    /** @return array<string, mixed> */
    private function finish(Process $process): array
    {
        $process->wait();
        $this->assertSame(0, $process->getExitCode(), "Alt süreç hatası:\n".$process->getErrorOutput().$process->getOutput());

        $result = json_decode($process->getOutput(), true);
        $this->assertIsArray($result, 'Alt süreç çıktısı JSON değil: '.bin2hex(substr($process->getOutput(), 0, 300)));

        return $result;
    }

    /**
     * InnoDB'de en az `$count` işlem kilit beklemesine geçene kadar bekler (en
     * çok 20 sn). Beklemesi gereken bir süreç erken biterse çıktısıyla düşer.
     *
     * @param  list<Process>  $processes
     */
    private function waitForLockWaits(int $count, array $processes): void
    {
        // MariaDB kilit beklemelerini başka tabloda gösterir ve tabloyu ancak son
        // okumadan 0,1 sn geçtiyse yeniler: daha sık sorulursa hep eskisi görünür.
        $mariadb = str_contains((string) DB::scalar('SELECT VERSION()'), 'MariaDB');
        // Yalnız bu testin veritabanı: aynı sunucuda koşan başka testin beklemesi sayılmaz.
        $waits = $mariadb
            ? 'SELECT COUNT(DISTINCT w.requesting_trx_id) FROM information_schema.INNODB_LOCK_WAITS w
                JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id
                JOIN information_schema.PROCESSLIST p ON p.ID = t.trx_mysql_thread_id WHERE p.DB = DATABASE()'
            : 'SELECT COUNT(DISTINCT w.requesting_engine_transaction_id) FROM performance_schema.data_lock_waits w
                JOIN performance_schema.threads t ON t.THREAD_ID = w.requesting_thread_id WHERE t.PROCESSLIST_DB = DATABASE()';
        $deadline = microtime(true) + 20;
        do {
            foreach ($processes as $p) {
                if (! $p->isRunning()) {
                    $this->fail("Alt süreç kilide girmeden bitti:\n".$p->getOutput().$p->getErrorOutput());
                }
            }
            $waiting = (int) DB::scalar($waits);
            if ($waiting >= $count) {
                return;
            }
            usleep($mariadb ? 150_000 : 20_000);
        } while (microtime(true) < $deadline);

        $list = collect(DB::select('SELECT db, command, state, info FROM information_schema.processlist WHERE command <> \'Sleep\''))
            ->map(fn ($r) => json_encode($r))->implode("\n");
        $this->fail("{$count} kilit beklemesi oluşmadı (görülen: {$waiting}).\n{$list}\n"
            .collect($processes)->map(fn (Process $p) => $p->getOutput().$p->getErrorOutput())->implode("\n"));
    }
}
