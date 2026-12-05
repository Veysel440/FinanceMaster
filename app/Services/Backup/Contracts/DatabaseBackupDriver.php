<?php

namespace App\Services\Backup\Contracts;

use Closure;

/** Veritabanının SQL dökümünü alan ve geri yükleyen araç (testlerde sahtesiyle değiştirilir). */
interface DatabaseBackupDriver
{
    /** Canlı veritabanının adı. */
    public function databaseName(): string;

    /**
     * Tutarlı bir döküm alır ve SQL metnini parça parça $onChunk'a verir.
     *
     * @param  Closure(string): void  $onChunk
     */
    public function dump(Closure $onChunk): void;

    /**
     * SQL parçalarını verilen veritabanına uygular. Önce o veritabanındaki
     * bütün tablolar silinir: sonuç, dökümdekinin aynısıdır.
     *
     * @param  iterable<string>  $sql
     */
    public function restore(iterable $sql, string $database): void;

    /**
     * Tablo başına satır sayısı (geri yükleme sonrası karşılaştırma için).
     *
     * @return array<string, int>
     */
    public function tableCounts(?string $database = null): array;
}
