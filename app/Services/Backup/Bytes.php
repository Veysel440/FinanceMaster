<?php

namespace App\Services\Backup;

/** Okunabilir boyut (intl eklentisi gerektirmez; yedek komutu onsuz da çalışmalı). */
class Bytes
{
    public static function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) max(0, $bytes);
        $unit = 0;
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $size : number_format($size, 1, ',', '.')).' '.$units[$unit];
    }
}
