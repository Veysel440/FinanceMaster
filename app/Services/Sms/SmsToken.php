<?php

namespace App\Services\Sms;

/**
 * SMS'teki bir parça (ADR 0021, aşama 2). Tarayıcı üretir, çözümleyici
 * türünü daraltır (sayı → tutar, sayı → kart) ve sözlük rolünü işaretler.
 */
final class SmsToken
{
    public const WORD = 'word';

    public const NUMBER = 'number';

    public const MONEY = 'money';

    public const DATE = 'date';

    public const TIME = 'time';

    public const CARD = 'card';

    public const MASK = 'mask';

    public const SYMBOL = 'symbol';

    public const PUNCT = 'punct';

    /** Sözlükte bulunan ifadenin türü (yalnızca ifadenin ilk parçasında dolu). */
    public ?string $vocab = null;

    /** Sözlük ifadesinin kendisi ("iptal edildi"). */
    public ?string $phrase = null;

    /** Kesin ya da puanlı sınıf ve ağırlığı (vocab = 'class' iken). */
    public ?string $class = null;

    public int $weight = 0;

    /** Bir sözlük ifadesinin parçası (işyeri adı olamaz). */
    public bool $inPhrase = false;

    /** Kişi adı ("Sayın AD SOYAD"). */
    public bool $isName = false;

    /** Tutar parçasına katılan para birimi kelimesi ya da simgesi. */
    public bool $consumed = false;

    /** Tutar: alt birim (kuruş). Sayı ve tutarda dolu. */
    public ?int $minor = null;

    /** Biçim belirsiz ("1.234": binlik mi, ondalık mı). */
    public bool $ambiguous = false;

    /** Tutarın para birimi (ISO 4217). */
    public ?string $currency = null;

    /** @var array{0: int, 1: int, 2: int|null}|null Tarih: [gün, ay, yıl ya da null]. */
    public ?array $date = null;

    /** Kartın son dört hanesi. */
    public ?string $last4 = null;

    /**
     * @param  string  $text  Özgün yazım (ek ayrılmış: "MIGROS'TAN" → "MIGROS").
     * @param  string  $fold  Sadeleştirilmiş küçük harf.
     * @param  int  $start  Sadeleştirilmiş metinde başlangıç (karakter).
     * @param  int  $end  Bitiş (dahil değil).
     * @param  bool  $suffix  Kesme işaretiyle ek almış ("MIGROS'TAN"): işyeri adı ipucu.
     */
    public function __construct(
        public string $kind,
        public string $text,
        public string $fold,
        public int $start,
        public int $end,
        public bool $suffix = false,
    ) {}

    public function isWord(): bool
    {
        return $this->kind === self::WORD;
    }
}
