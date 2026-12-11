<?php

/*
 * Bir ayrıştırma yuvasını tutar, "held" yazar ve uyur: testi yapan süreç
 * bu süreci öldürür ve yuvanın kendiliğinden boşaldığını doğrular.
 *
 * Kullanım: php hold-slot.php <yuva-dizini> <yuva-sayısı> [saniye]
 */

use App\Services\Import\Isolation\ParseSlots;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$lease = (new ParseSlots($argv[1], (int) $argv[2], 0.0))->acquire();
echo "held\n";
sleep((int) ($argv[3] ?? 300));
