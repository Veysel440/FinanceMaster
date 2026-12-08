<?php

namespace App\Services\Sms;

/**
 * Tek geçişli belirteç tarayıcı (ADR 0021, aşama 2).
 *
 * Metin soldan sağa bir kez okunur; her karaktere sabit sayıda bakılır.
 * Geri izleme yapan düzenli ifade kullanılmaz: kötü niyetli bir metin
 * çözümlemeyi uzatamaz. Kısa parçaların (en çok 32 karakter) biçimi
 * sınırlı, çapalı ifadelerle denetlenir.
 *
 * Üretilen türler: kelime, sayı (tarih ve saat ayrılır), maske ("****"),
 * para simgesi, noktalama. Tutar ve kart, sözlük gerektirdiği için
 * çözümleyicide (SmsParser) belirlenir.
 */
final class SmsLexer
{
    /** Bir sayı parçası en fazla bu kadar karakter olabilir; ötesi tek parça "çöp" sayıdır. */
    private const MAX_NUMBER = 32;

    /** Sayıların içinde geçebilen ayırıcılar. */
    private const NUMBER_SEPARATORS = ['.' => true, ',' => true, '/' => true, '-' => true, ':' => true];

    /** Kelimenin içinde (iki harf arasında) kalabilen işaretler: "H&M", "AMAZON.COM.TR", "SOK-MARKET". */
    private const WORD_JOINERS = ['&' => true, '.' => true, '-' => true, '_' => true];

    private const SYMBOLS = ['₺' => true, '$' => true, '€' => true, '£' => true];

    private const APOSTROPHE = "'";

    /** @return list<SmsToken> */
    public function tokenize(string $text): array
    {
        $chars = mb_str_split($text);
        $n = count($chars);
        $tokens = [];
        $i = 0;

        while ($i < $n) {
            $ch = $chars[$i];

            if ($ch === ' ') {
                $i++;

                continue;
            }

            if (self::isDigit($ch)) {
                $i = $this->number($chars, $n, $i, $tokens);

                continue;
            }

            if (self::isLetter($ch)) {
                $i = $this->word($chars, $n, $i, $tokens);

                continue;
            }

            if ($ch === '*') {
                $j = $i;
                while ($j < $n && $chars[$j] === '*') {
                    $j++;
                }
                $tokens[] = new SmsToken(SmsToken::MASK, str_repeat('*', $j - $i), '*', $i, $j);
                $i = $j;

                continue;
            }

            $kind = isset(self::SYMBOLS[$ch]) ? SmsToken::SYMBOL : SmsToken::PUNCT;
            $tokens[] = new SmsToken($kind, $ch, $ch, $i, $i + 1);
            $i++;
        }

        return $tokens;
    }

    /**
     * Rakamla başlayan parça. Ayırıcı yalnızca arkasından rakam geliyorsa
     * parçaya katılır ("12,50." cümle sonu noktasını almaz).
     *
     * - Saat ayırıcısı ":" yalnızca 1–2 haneden sonra ya da saat içinde.
     * - Tam bir tarihten sonra gelen "-" parçayı bitirir ("12.03.2026-14:35").
     * - Ayırıcısız sayıya bitişik harfler kelime olur ("3D", "4G"); para birimi
     *   kelimesi ayrı kalır ("45TL").
     *
     * @param  list<string>  $chars
     * @param  list<SmsToken>  $tokens
     */
    private function number(array $chars, int $n, int $i, array &$tokens): int
    {
        $j = $i;
        $raw = '';
        $hasSeparator = false;
        $hasColon = false;

        while ($j < $n) {
            $ch = $chars[$j];
            if (self::isDigit($ch)) {
                $raw .= $ch;
                $j++;
            } elseif (isset(self::NUMBER_SEPARATORS[$ch]) && $j + 1 < $n && self::isDigit($chars[$j + 1])) {
                if ($ch === ':') {
                    $isTimeStart = ! $hasSeparator && strlen($raw) <= 2;
                    if (! $isTimeStart && ! $hasColon) {
                        break;
                    }
                    $hasColon = true;
                } elseif ($hasColon) {
                    break;
                } elseif ($ch === '-' && preg_match('/^\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}$/', $raw) === 1) {
                    break;
                }
                $hasSeparator = true;
                $raw .= $ch;
                $j++;
            } else {
                break;
            }
            if (strlen($raw) > self::MAX_NUMBER) {
                // Uzun rakam dizisi (hesap no, IBAN parçası): sonuna kadar tek parça.
                while ($j < $n && (self::isDigit($chars[$j]) || isset(self::NUMBER_SEPARATORS[$chars[$j]]))) {
                    $j++;
                }
                $tokens[] = new SmsToken(SmsToken::NUMBER, '#', '#', $i, $j);

                return $j;
            }
        }

        // "3D Secure", "A101" gibi sayıyla başlayan ad: ayırıcısız sayı + bitişik harfler.
        if (! $hasSeparator && $j < $n && self::isLetter($chars[$j])) {
            $k = $j;
            $letters = '';
            while ($k < $n && (self::isLetter($chars[$k]) || self::isDigit($chars[$k]))) {
                $letters .= $chars[$k];
                $k++;
            }
            if (! isset(SmsVocabulary::shared()->currencies[SmsText::fold($letters)])) {
                $word = $raw.$letters;
                $tokens[] = new SmsToken(SmsToken::WORD, $word, SmsText::fold($word), $i, $k);

                return $k;
            }
        }

        $token = new SmsToken(SmsToken::NUMBER, $raw, $raw, $i, $j);
        $this->classifyNumber($token);
        $tokens[] = $token;

        // Sayıya gelen ek ("14:35'te", "3'er"): ayrı kelime olmasın.
        if ($j + 1 < $n && $chars[$j] === self::APOSTROPHE && self::isLetter($chars[$j + 1])) {
            $token->suffix = true;
            $j++;
            while ($j < $n && self::isLetter($chars[$j])) {
                $j++;
            }
        }

        return $j;
    }

    /** Sayının saat, tarih ya da tutar biçimi. */
    private function classifyNumber(SmsToken $token): void
    {
        $raw = $token->text;

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $raw, $m) === 1) {
            if ((int) $m[1] <= 23 && (int) $m[2] <= 59 && (int) ($m[3] ?? 0) <= 59) {
                $token->kind = SmsToken::TIME;
            }

            return;
        }

        // gg.aa.yyyy, gg/aa/yy, gg-aa-yyyy (aynı ayırıcı iki kez).
        if (preg_match('/^(\d{1,2})([.\/-])(\d{1,2})\2(\d{2}|\d{4})$/', $raw, $m) === 1) {
            $year = strlen($m[4]) === 2 ? 2000 + (int) $m[4] : (int) $m[4];
            if (checkdate((int) $m[3], (int) $m[1], $year)) {
                $token->kind = SmsToken::DATE;
                $token->date = [(int) $m[1], (int) $m[3], $year];
            }

            return;
        }

        // gg/aa: eğik çizgi tutarda kullanılmaz, tarih sayılır. "12.03" tutar da olabilir: çözümleyici karar verir.
        if (preg_match('/^(\d{1,2})\/(\d{1,2})$/', $raw, $m) === 1) {
            if (checkdate((int) $m[2], (int) $m[1], 2000)) {
                $token->kind = SmsToken::DATE;
                $token->date = [(int) $m[1], (int) $m[2], null];
            }

            return;
        }

        [$minor, $ambiguous] = self::amount($raw);
        $token->minor = $minor;
        $token->ambiguous = $ambiguous;
    }

    /**
     * Türk ve İngiliz yazımını birlikte çözer:
     *
     * - Son ayırıcıdan sonra 1–2 hane: ondalık ("1.234,56", "1,234.56", "12.5").
     * - Son ayırıcıdan sonra 3 hane: binlik ("1.234" → 1234). Tek binlik
     *   ayırıcılı sayı belirsizdir; güven puanı düşer.
     * - Binlik ayırıcıları aynı karakter ve gruplar üç haneli olmalıdır.
     *
     * @return array{0: int|null, 1: bool} [kuruş ya da null, belirsiz mi]
     */
    public static function amount(string $raw): array
    {
        if (preg_match('/^\d{1,12}$/', $raw) === 1) {
            return [self::capped((int) $raw * 100), false];
        }
        if (preg_match('/^[\d.,]{1,20}$/', $raw) !== 1) {
            return [null, false];
        }

        $last = max((int) strrpos($raw, '.'), (int) strrpos($raw, ','));
        $tail = substr($raw, $last + 1);
        $head = substr($raw, 0, $last);
        $separator = $raw[$last];

        if (strlen($tail) <= 2) {
            // Ondalık: baştaki kısımda yalnızca diğer karakterle binlik ayrımı olabilir.
            $thousands = $separator === ',' ? '.' : ',';
            if (str_contains($head, $separator) || ! self::groupsOfThree($head, $thousands)) {
                return [null, false];
            }
            $units = (int) str_replace($thousands, '', $head);

            return [self::capped($units * 100 + (int) str_pad($tail, 2, '0')), false];
        }

        if (strlen($tail) !== 3) {
            return [null, false];
        }
        // Binlik: bütün ayırıcılar aynı karakter, gruplar üç haneli.
        if (! self::groupsOfThree($raw, $separator) || str_contains($raw, $separator === ',' ? '.' : ',')) {
            return [null, false];
        }

        return [self::capped((int) str_replace($separator, '', $raw) * 100), substr_count($raw, $separator) === 1];
    }

    /** "1.234.567" ya da ayırıcısız "1234": ilk grup 1–3, diğerleri tam 3 hane. */
    private static function groupsOfThree(string $number, string $separator): bool
    {
        if (! str_contains($number, $separator)) {
            return preg_match('/^\d{1,12}$/', $number) === 1;
        }
        $groups = explode($separator, $number);
        $first = array_shift($groups);
        if (preg_match('/^\d{1,3}$/', $first) !== 1) {
            return false;
        }
        foreach ($groups as $group) {
            if (preg_match('/^\d{3}$/', $group) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** Bir milyar sınırı (işlem tutarı kuralıyla aynı); ötesi tutar sayılmaz. */
    private static function capped(int $minor): ?int
    {
        return $minor > 99_999_999_999 ? null : $minor;
    }

    /**
     * Harfle başlayan parça: harf ve rakamlar, iki harf/rakam arasındaki
     * birleştiriciler. Kesme işaretinden sonraki ek ayrılır ("MIGROS'TAN").
     *
     * @param  list<string>  $chars
     * @param  list<SmsToken>  $tokens
     */
    private function word(array $chars, int $n, int $i, array &$tokens): int
    {
        $j = $i;
        $word = '';
        while ($j < $n) {
            $ch = $chars[$j];
            if (self::isLetter($ch) || self::isDigit($ch)) {
                $word .= $ch;
                $j++;
            } elseif (isset(self::WORD_JOINERS[$ch]) && $j + 1 < $n && (self::isLetter($chars[$j + 1]) || self::isDigit($chars[$j + 1])) && self::isLetter($chars[$j - 1])) {
                $word .= $ch;
                $j++;
            } else {
                break;
            }
        }

        $end = $j;
        $suffix = false;
        if ($j + 1 < $n && $chars[$j] === self::APOSTROPHE && self::isLetter($chars[$j + 1])) {
            $suffix = true;
            $j++;
            while ($j < $n && self::isLetter($chars[$j])) {
                $j++;
            }
        }

        // Maskeli kart numarası tek kelime olarak gelebilir: "XXXX1234", "XXXX-XXXX-1234".
        if (preg_match('/^(?:[xX]{2,8}-?){1,4}(\d{4})$/', $word, $m) === 1) {
            $digitsAt = $i + strlen($word) - 4;
            $tokens[] = new SmsToken(SmsToken::MASK, substr($word, 0, -4), '*', $i, $digitsAt);
            $tokens[] = new SmsToken(SmsToken::NUMBER, $m[1], $m[1], $digitsAt, $end);

            return $j;
        }

        // "XXXX" maskesi: yalnızca x'lerden oluşan en az üç harf.
        if (mb_strlen($word) >= 3 && trim(strtolower($word), 'x') === '') {
            $tokens[] = new SmsToken(SmsToken::MASK, $word, '*', $i, $end);

            return $j;
        }

        $tokens[] = new SmsToken(SmsToken::WORD, $word, SmsText::fold($word), $i, $end, $suffix);

        return $j;
    }

    private static function isDigit(string $ch): bool
    {
        return $ch >= '0' && $ch <= '9' && strlen($ch) === 1;
    }

    private static function isLetter(string $ch): bool
    {
        if (strlen($ch) === 1) {
            return ctype_alpha($ch);
        }

        return preg_match('/^\p{L}$/u', $ch) === 1;
    }
}
