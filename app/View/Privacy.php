<?php

namespace App\View;

/**
 * Gizlilik modu: açıkken tutarların rakamları sayfaya yazılmaz ("₺•••").
 * Tercih bu tarayıcıdaki "privacy" çerezinde durur (şifreli, HttpOnly).
 */
final class Privacy
{
    public const COOKIE = 'privacy';

    public static function enabled(): bool
    {
        return request()->cookie(self::COOKIE) === 'on';
    }
}
