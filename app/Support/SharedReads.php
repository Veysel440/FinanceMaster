<?php

namespace App\Support;

use Closure;

/**
 * Yalnızca okuyan bir hesap boyunca aynı veriyi bir kez okur (ADR 0065). Genel bakışta
 * plan, fon, sağlık ve tahmin aynı hesap, kural ve kredileri ayrı ayrı okuyordu.
 *
 * block() dışında hiçbir şey saklanmaz: her çağrı yeniden okur. Blok bitince, hata
 * olsa bile değerler bırakılır; istekler ve kullanıcılar arasında kalmaz. Blok içinde
 * kayıt yazılmaz. Anahtar kullanıcı kimliğini içerir.
 */
final class SharedReads
{
    /** @var array<string, mixed>|null Yalnızca blok sürerken dizidir. */
    private ?array $values = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function block(Closure $work): mixed
    {
        $reads = app(self::class);
        // İç içe blok dıştakini kullanır.
        if ($reads->values !== null) {
            return $work();
        }
        $reads->values = [];
        try {
            return $work();
        } finally {
            $reads->values = null;
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $load
     * @return T
     */
    public static function get(string $key, Closure $load): mixed
    {
        $reads = app(self::class);
        if ($reads->values === null) {
            return $load();
        }
        if (! array_key_exists($key, $reads->values)) {
            $value = $load();
            $reads->values[$key] = $value;
        }

        return $reads->values[$key];
    }

    public static function active(): bool
    {
        return app(self::class)->values !== null;
    }
}
