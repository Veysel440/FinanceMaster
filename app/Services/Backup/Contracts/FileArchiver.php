<?php

namespace App\Services\Backup\Contracts;

use Closure;

/** Kullanıcı dosyalarının (storage/app/public) arşivlenmesi ve geri yüklenmesi. */
interface FileArchiver
{
    /**
     * Klasörün gzip'li tar arşivini parça parça $onChunk'a verir.
     *
     * @param  Closure(string): void  $onChunk
     */
    public function archive(string $directory, Closure $onChunk): void;

    /**
     * Arşivi $directory'nin yerine koyar. Arşiv önce ayrı bir klasöre açılır
     * ve denetlenir; sorun yoksa eski klasör kenara alınıp yenisi yerleştirilir.
     *
     * @param  iterable<string>  $archive
     * @return string Eski klasörün taşındığı yol.
     */
    public function restore(iterable $archive, string $directory): string;
}
