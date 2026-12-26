<?php

namespace App\Domain\Stocks;

use RuntimeException;

/** Bedelli hakkıyla ilgili kayıt defterle uyuşmuyor. */
final class RightsRefused extends RuntimeException
{
    /** O gün doğmuş bir hak yok. */
    public const NONE = 'none';

    /** Hakkın son günü geçmiş. */
    public const LATE = 'late';

    /** Kalandan çok hak yazılmış. */
    public const MANY = 'many';

    /** Kullanılan hakkın fiyatı bedellininkinden farklı. */
    public const PRICE = 'price';

    /** Önceki bedellinin hakkı bitmeden yeni bölünme yazılmış. */
    public const OPEN = 'open';

    /**
     * @param  self::*  $reason
     * @param  string  $day  Süreyle ilgili nedenlerde hakkın son günü, diğerlerinde kaydın günü.
     */
    public function __construct(
        public readonly string $reason,
        public readonly string $day,
        public readonly int $left = 0,
        public readonly int $asked = 0,
    ) {
        parent::__construct($reason);
    }
}
