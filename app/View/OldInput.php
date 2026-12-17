<?php

namespace App\View;

/**
 * Seçim listelerinde eski girdi. Alana dizi gönderilirse (category_id[]=…)
 * doğrulama reddeder ama form yeniden çizilirken dizi metne çevrilemez;
 * o durumda kayıtlı değere dönülür.
 */
final class OldInput
{
    public static function text(string $key, int|string|null $fallback = null): string
    {
        $value = old($key, $fallback);

        return (string) (is_scalar($value) ? $value : $fallback);
    }
}
