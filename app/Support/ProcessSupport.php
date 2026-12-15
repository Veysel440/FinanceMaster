<?php

namespace App\Support;

/**
 * Bu PHP alt süreç başlatabiliyor mu? Paylaşımlı sunucular proc_* işlevlerini
 * `disable_functions` ile kapatır; PHP 8'de kapalı işlev hiç tanımlı değildir,
 * çağrısı istisna değil ölümcül hata (Error) verir. Bu yüzden önce sorulur.
 */
class ProcessSupport
{
    private const NEEDED = ['proc_open', 'proc_close', 'proc_get_status', 'proc_terminate'];

    public function available(): bool
    {
        return $this->missing() === [];
    }

    /** @return list<string> Kapalı olan gerekli işlevler. */
    public function missing(): array
    {
        return array_values(array_filter(self::NEEDED, fn (string $name) => ! function_exists($name)));
    }
}
