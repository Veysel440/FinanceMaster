<?php

namespace App\Services\Backup;

use App\Services\Backup\Contracts\DatabaseBackupDriver;
use App\Services\Backup\Exceptions\BackupException;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Pdo\Mysql;

/**
 * MySQL/MariaDB için mysqldump ve mysql istemcisi.
 *
 * - Döküm `--single-transaction` ile alınır: tablolar kilitlenmez, uygulama
 *   çalışmaya devam ederken tutarlı bir anlık görüntü yazılır (InnoDB).
 * - Parola komut satırına yazılmaz (süreç listesinde görünürdü); yalnızca
 *   sahibinin okuyabildiği geçici bir seçenek dosyasıyla verilir ve iş
 *   bitince silinir.
 */
class MysqlBackupDriver implements DatabaseBackupDriver
{
    private const TARGET_CONNECTION = 'backup_target';

    public function databaseName(): string
    {
        return (string) $this->config()['database'];
    }

    public function dump(Closure $onChunk): void
    {
        $this->withOptionsFile(function (string $optionsFile) use ($onChunk) {
            StreamingProcess::run([
                (string) config('backup.binaries.dump'),
                "--defaults-extra-file={$optionsFile}",
                '--single-transaction',
                '--quick',
                '--no-tablespaces',
                '--hex-blob',
                '--skip-lock-tables',
                '--default-character-set=utf8mb4',
                $this->databaseName(),
            ], onOutput: $onChunk);
        });
    }

    public function restore(iterable $sql, string $database): void
    {
        self::assertDatabaseName($database);
        $exists = DB::connection()->selectOne('SELECT 1 AS found FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$database]);
        if ($exists === null) {
            throw new BackupException("{$database} veritabanı yok ya da bu kullanıcının ona erişimi yok; önce oluşturup yetki verin.");
        }
        $this->connectionFor($database)->getSchemaBuilder()->dropAllTables();

        $this->withOptionsFile(function (string $optionsFile) use ($sql, $database) {
            StreamingProcess::run([
                (string) config('backup.binaries.client'),
                "--defaults-extra-file={$optionsFile}",
                '--default-character-set=utf8mb4',
                $database,
            ], input: $sql);
        });

        DB::purge(self::TARGET_CONNECTION);
    }

    public function tableCounts(?string $database = null): array
    {
        $connection = $this->connectionFor($database ?? $this->databaseName());
        $counts = [];
        // Şema verilmezse MySQL sunucudaki bütün veritabanlarının tablolarını döndürür.
        foreach ($connection->getSchemaBuilder()->getTableListing($connection->getDatabaseName(), false) as $table) {
            $counts[$table] = $connection->table($table)->count();
        }
        ksort($counts);

        return $counts;
    }

    public static function assertDatabaseName(string $database): void
    {
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) !== 1) {
            throw new BackupException("Geçersiz veritabanı adı: {$database}");
        }
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        $name = (string) config('database.default');
        $config = (array) config("database.connections.{$name}");
        if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new BackupException('Yedekleme yalnızca MySQL/MariaDB veritabanını destekler.');
        }

        return $config;
    }

    private function connectionFor(string $database): Connection
    {
        if ($database === $this->databaseName()) {
            return DB::connection();
        }

        config(['database.connections.'.self::TARGET_CONNECTION => array_merge($this->config(), ['database' => $database])]);
        DB::purge(self::TARGET_CONNECTION);

        return DB::connection(self::TARGET_CONNECTION);
    }

    /**
     * @param  Closure(string): void  $callback
     */
    private function withOptionsFile(Closure $callback): void
    {
        $config = $this->config();
        $lines = ['[client]', 'user='.self::quote((string) $config['username']), 'password='.self::quote((string) $config['password'])];
        if (! empty($config['unix_socket'])) {
            $lines[] = 'socket='.self::quote((string) $config['unix_socket']);
        } else {
            $lines[] = 'host='.self::quote((string) $config['host']);
            $lines[] = 'port='.(int) $config['port'];
        }

        // TLS: uygulamanın kendi bağlantısıyla aynı güven düzeyi. Sertifika
        // yetkilisi (MYSQL_ATTR_SSL_CA) verilmişse sunucu sertifikası onunla
        // doğrulanır. Verilmemişse MariaDB istemcisinin varsayılan doğrulaması
        // kapatılır; aksi hâlde MySQL'in kendinden imzalı sertifikasında
        // bağlanamaz. ([client-mariadb] grubunu MySQL araçları okumaz.)
        $ca = $this->sslCa($config);
        if ($ca !== null) {
            $lines[] = 'ssl-ca='.self::quote($ca);
        } else {
            $lines[] = '[client-mariadb]';
            $lines[] = 'disable-ssl-verify-server-cert';
        }

        $file = tempnam(sys_get_temp_dir(), 'fmdb');
        if ($file === false) {
            throw new BackupException('Geçici dosya oluşturulamadı.');
        }

        try {
            // İzin, içerik yazılmadan önce daraltılır.
            chmod($file, 0600);
            file_put_contents($file, implode("\n", $lines)."\n");
            $callback($file);
        } finally {
            @unlink($file);
        }
    }

    /** @param  array<string, mixed>  $config */
    private function sslCa(array $config): ?string
    {
        foreach ((array) ($config['options'] ?? []) as $option => $value) {
            // PDO::MYSQL_ATTR_SSL_CA (PHP 8.4'te Pdo\Mysql::ATTR_SSL_CA ile aynı değer).
            if ($option === (defined('Pdo\Mysql::ATTR_SSL_CA') ? Mysql::ATTR_SSL_CA : \PDO::MYSQL_ATTR_SSL_CA)
                && is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * MySQL seçenek dosyası değeri: tırnak içinde, ters bölü, tırnak ve satır
     * sonları kaçışlı. Satır sonu kaçışlanmasaydı parolaya gömülü bir satır
     * dosyaya yeni bir seçenek ekleyebilirdi.
     */
    private static function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $value).'"';
    }
}
