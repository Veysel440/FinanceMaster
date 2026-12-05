<?php

namespace Tests\Support\Backup;

use App\Services\Backup\Contracts\DatabaseBackupDriver;
use Closure;

/** mysqldump/mysql yerine geçer: döküm sabit SQL'dir, geri yükleme belleğe alınır. */
class FakeDatabaseDriver implements DatabaseBackupDriver
{
    public const MARKER = 'gizli-musteri-verisi';

    public string $sql;

    /** @var array<string, string> veritabanı => geri yüklenen SQL */
    public array $restored = [];

    public bool $complete = true;

    public function __construct(public string $name = 'finance_test')
    {
        $lines = ["-- MySQL dump\n", "DROP TABLE IF EXISTS `users`;\n"];
        for ($i = 0; $i < 4000; $i++) {
            $lines[] = "INSERT INTO `users` VALUES ({$i},'".self::MARKER."-{$i}','çğışöü');\n";
        }
        $this->sql = implode('', $lines);
    }

    public function databaseName(): string
    {
        return $this->name;
    }

    public function dump(Closure $onChunk): void
    {
        foreach (str_split($this->sql, 10000) as $chunk) {
            $onChunk($chunk);
        }
        if ($this->complete) {
            $onChunk("-- Dump completed on 2026-12-05  3:30:00\n");
        }
    }

    public function restore(iterable $sql, string $database): void
    {
        $this->restored[$database] = '';
        foreach ($sql as $chunk) {
            $this->restored[$database] .= $chunk;
        }
    }

    public function tableCounts(?string $database = null): array
    {
        return ['transactions' => 12, 'users' => 4000];
    }
}
