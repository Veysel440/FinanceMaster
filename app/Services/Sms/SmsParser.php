<?php

namespace App\Services\Sms;

/**
 * Banka SMS'ini çözümler (ADR 0021, aşama 2–4). Bütün adımlar belirteç
 * listesi üzerinde doğrusal geçişlerdir:
 *
 * 1. Tutar: sayı + bitişik para birimi ("1.234,56 TL", "TL 45", "₺12,90").
 * 2. Sözlük: her kelimeden en uzun ifade (önek ağacı). Alt bilgi ifadesinden
 *    ("MERSİS", "RET yaz") sonrası atılır.
 * 3. Kart: "****1234", "5528 **** **** 1234", "1234 ile biten".
 * 4. Tarih ("12.03 tarihinde"), kişi adı ("Sayın AD SOYAD"), taksit ("3 taksit").
 * 5. Sınıf: kesin ifadeler önceliklidir (doğrulama kodu > reddedilen > iptal >
 *    kart ödemesi > nakit çekim); yoksa ağırlıklar toplanır, eşitlikte güvenli
 *    taraf (bilgi, belirsiz) kazanır.
 * 6. Tutar seçimi: önünde (en çok 3 parça) ya da hemen arkasında bakiye/limit/
 *    borç/puan/ücret geçen tutarlar elenir; kalanlardan sınıfı belirleyen
 *    ifadeye en yakın olan seçilir.
 * 7. İşyeri: sözlük dışı kelime grupları aday olur; büyük harf, kesme işaretli
 *    ek ("MIGROS'TAN") ve "işyerinde" komşuluğu puan katar.
 * 8. Kalıp: belirteç türleri ve sözlük ifadelerinden oluşan dizi; işyeri ve
 *    kişi adı yer tutucuya iner. Kalıbın kendisi saklanmaz, yalnızca HMAC'i.
 */
final class SmsParser
{
    /** Tutarın önünde bağlam aranan parça sayısı. */
    private const CONTEXT_WINDOW = 3;

    /** "Sayın" sonrası en fazla bu kadar kelime ad sayılır. */
    private const NAME_WORDS = 4;

    /** İşyeri adı en fazla bu kadar karakter (işlem açıklaması sınırı). */
    public const MAX_MERCHANT = 255;

    /**
     * Birleştirici noktalama: grup içinde kalabilir ("SHELL - KADIKOY", "H & M").
     * Nokta yoktur: kelime içindeki nokta ("AMAZON.COM.TR") zaten kelimeye
     * katılır; boşluklu nokta cümle sonudur.
     */
    private const GROUP_JOINERS = ['&' => true, '-' => true, '/' => true, '+' => true];

    public function __construct(
        private SmsLexer $lexer = new SmsLexer,
        private ?SmsVocabulary $vocabulary = null,
    ) {}

    public function parse(string $text): SmsParse
    {
        $vocabulary = $this->vocabulary ?? SmsVocabulary::shared();
        $tokens = $this->lexer->tokenize($text);

        $this->markMoney($tokens, $vocabulary);
        $tokens = $this->markVocabulary($tokens, $vocabulary);
        $this->markCards($tokens);
        $this->markDates($tokens);
        $this->markNames($tokens);
        $installments = $this->installments($tokens);

        [$class, $anchor, $classConfidence] = $this->classify($tokens, $vocabulary);
        [$amounts, $amountIndex, $amountConfidence, $moneyAt] = $this->amounts($tokens, $anchor);
        [$groups, $members] = $this->groups($tokens, $text);
        [$merchantIndex, $merchantConfidence] = $this->merchant($groups);

        $last4 = null;
        $date = null;
        foreach ($tokens as $token) {
            if ($token->kind === SmsToken::CARD && $last4 === null) {
                $last4 = $token->last4;
            }
            if ($token->kind === SmsToken::DATE && $date === null) {
                $date = $token->date;
            }
        }

        return new SmsParse(
            class: $class,
            amounts: $amounts,
            amountIndex: $amountIndex,
            amountConfidence: $amountConfidence,
            groups: array_map(fn (array $g) => ['text' => $g['text'], 'score' => $g['score']], $groups),
            merchantIndex: $merchantIndex,
            merchantConfidence: $merchantConfidence,
            classConfidence: $classConfidence,
            last4: $last4,
            date: $date,
            installments: $installments,
            shape: $this->shape($tokens, $members, $moneyAt),
        );
    }

    /** @param  list<SmsToken>  $tokens */
    private function markMoney(array $tokens, SmsVocabulary $vocabulary): void
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token->kind !== SmsToken::NUMBER || $token->minor === null) {
                continue;
            }
            $next = $tokens[$i + 1] ?? null;
            $prev = $tokens[$i - 1] ?? null;
            if ($next !== null && ($currency = $this->currencyOf($next, $vocabulary)) !== null) {
                $next->consumed = true;
            } elseif ($prev !== null && ! $prev->consumed && ($currency = $this->currencyOf($prev, $vocabulary)) !== null) {
                $prev->consumed = true;
            } else {
                continue;
            }
            $token->kind = SmsToken::MONEY;
            $token->currency = $currency;
        }
    }

    private function currencyOf(SmsToken $token, SmsVocabulary $vocabulary): ?string
    {
        return match ($token->kind) {
            SmsToken::SYMBOL => $vocabulary->currencies[$token->text] ?? null,
            SmsToken::WORD => $vocabulary->currencies[$token->fold] ?? null,
            default => null,
        };
    }

    /**
     * @param  list<SmsToken>  $tokens
     * @return list<SmsToken> Alt bilgiden önceki parçalar.
     */
    private function markVocabulary(array $tokens, SmsVocabulary $vocabulary): array
    {
        $count = count($tokens);
        $i = 0;
        while ($i < $count) {
            $token = $tokens[$i];
            if (! $token->isWord() || $token->consumed) {
                $i++;

                continue;
            }
            $match = $vocabulary->longestAt($tokens, $i);
            if ($match === null) {
                $i++;

                continue;
            }
            if ($match['entry']['type'] === SmsVocabulary::TERMINATOR) {
                return array_slice($tokens, 0, $i);
            }
            $token->vocab = $match['entry']['type'];
            $token->phrase = $match['phrase'];
            $token->class = $match['entry']['class'] ?? null;
            $token->weight = $match['entry']['weight'] ?? 0;
            for ($k = $i; $k < $i + $match['length']; $k++) {
                $tokens[$k]->inPhrase = true;
            }
            $i += $match['length'];
        }

        return $tokens;
    }

    /** @param  list<SmsToken>  $tokens */
    private function markCards(array $tokens): void
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->kind === SmsToken::MASK && ! $token->consumed) {
                // Maske, araya giren maske ve dört haneli gruplar; son dört hane kartındır.
                $j = $i;
                $last4 = null;
                $lastAt = null;
                // Maske grupları tireyle de ayrılabilir: "XXXX-XXXX-1234".
                while ($j < $count && ($tokens[$j]->kind === SmsToken::MASK || $this->isFourDigits($tokens[$j])
                    || ($tokens[$j]->kind === SmsToken::PUNCT && $tokens[$j]->text === '-' && isset($tokens[$j + 1]) && ($tokens[$j + 1]->kind === SmsToken::MASK || $this->isFourDigits($tokens[$j + 1]))))) {
                    if ($this->isFourDigits($tokens[$j])) {
                        $last4 = $tokens[$j]->text;
                        $lastAt = $j;
                    }
                    $j++;
                }
                if ($last4 === null) {
                    continue;
                }
                $token->kind = SmsToken::CARD;
                $token->last4 = $last4;
                for ($k = $i + 1; $k <= $lastAt; $k++) {
                    $tokens[$k]->consumed = true;
                }
                // Önündeki kart numarası başı (BIN): "5528 **** 1234".
                $prev = $tokens[$i - 1] ?? null;
                if ($prev !== null && $prev->kind === SmsToken::NUMBER && preg_match('/^\d{4,6}$/', $prev->text) === 1) {
                    $prev->consumed = true;
                }
                $i = $lastAt;

                continue;
            }

            if ($token->vocab === SmsVocabulary::CARD_SUFFIX) {
                $prev = $tokens[$i - 1] ?? null;
                if ($prev !== null && $this->isFourDigits($prev)) {
                    $prev->kind = SmsToken::CARD;
                    $prev->last4 = $prev->text;
                }
            }
        }
    }

    private function isFourDigits(SmsToken $token): bool
    {
        return $token->kind === SmsToken::NUMBER && ! $token->consumed && strlen($token->text) === 4 && ctype_digit($token->text);
    }

    /** "12.03 tarihinde": noktalı gün.ay, arkasından "tarih" geliyorsa tarihtir. @param  list<SmsToken>  $tokens */
    private function markDates(array $tokens): void
    {
        $count = count($tokens);
        for ($i = 0; $i < $count - 1; $i++) {
            $token = $tokens[$i];
            if ($token->kind !== SmsToken::NUMBER || ! str_starts_with($tokens[$i + 1]->fold, 'tarih')) {
                continue;
            }
            if (preg_match('/^(\d{1,2})\.(\d{1,2})$/', $token->text, $m) === 1 && checkdate((int) $m[2], (int) $m[1], 2000)) {
                $token->kind = SmsToken::DATE;
                $token->date = [(int) $m[1], (int) $m[2], null];
                $token->minor = null;
            }
        }
    }

    /** @param  list<SmsToken>  $tokens */
    private function markNames(array $tokens): void
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->vocab !== SmsVocabulary::NAME_LEAD) {
                continue;
            }
            $j = $i + 1;
            while ($j < $count && $tokens[$j]->inPhrase && $tokens[$j]->vocab === null) {
                $j++; // Çok kelimeli ifadenin kalanı ("degerli musterimiz").
            }
            for ($taken = 0; $j < $count && $taken < self::NAME_WORDS; $j++, $taken++) {
                $token = $tokens[$j];
                if (! $token->isWord() || $token->inPhrase || $token->consumed) {
                    break;
                }
                $token->isName = true;
            }
        }
    }

    /** "3 taksit", "3 taksitli", "taksit sayisi: 3". @param  list<SmsToken>  $tokens */
    private function installments(array $tokens): ?int
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->vocab !== SmsVocabulary::INSTALLMENT) {
                continue;
            }
            $candidates = [$tokens[$i - 1] ?? null];
            $j = $i + 1;
            while ($j < $count && ($tokens[$j]->inPhrase && $tokens[$j]->vocab === null || $tokens[$j]->kind === SmsToken::PUNCT)) {
                $j++;
            }
            $candidates[] = $tokens[$j] ?? null;
            foreach ($candidates as $candidate) {
                if ($candidate !== null && $candidate->kind === SmsToken::NUMBER && ! $candidate->consumed && ctype_digit($candidate->text)) {
                    $n = (int) $candidate->text;
                    if ($n >= 2 && $n <= 36) {
                        $candidate->consumed = true; // İşyeri adına karışmasın ("SHELL 3 taksitli").

                        return $n;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  list<SmsToken>  $tokens
     * @return array{0: string, 1: int|null, 2: float} [sınıf, sınıfı belirleyen parçanın sırası, güven]
     */
    private function classify(array $tokens, SmsVocabulary $vocabulary): array
    {
        $hard = [];
        $scores = [];
        $anchors = [];
        $best = [];
        foreach ($tokens as $i => $token) {
            if ($token->vocab === SmsVocabulary::HARD) {
                $hard[$token->class] ??= $i;
            } elseif ($token->vocab === SmsVocabulary::SCORED) {
                $class = (string) $token->class;
                $scores[$class] = ($scores[$class] ?? 0) + $token->weight;
                if ($token->weight > ($best[$class] ?? 0)) {
                    $best[$class] = $token->weight;
                    $anchors[$class] = $i;
                }
            }
        }

        foreach ($vocabulary->hardOrder as $class) {
            if (isset($hard[$class])) {
                return [$class, $hard[$class], 1.0];
            }
        }

        if ($scores === []) {
            return [SmsParse::UNKNOWN, null, 0.0];
        }
        arsort($scores);
        $ranked = array_keys($scores);
        $top = $scores[$ranked[0]];
        $tied = array_keys($scores, $top, true);
        if (count($tied) > 1) {
            // Eşitlik: güvenli taraf. Bilgi mesajı yanlışlıkla işleme dönüşmesin.
            return in_array(SmsParse::INFO, $tied, true)
                ? [SmsParse::INFO, $anchors[SmsParse::INFO], 0.5]
                : [SmsParse::UNKNOWN, null, 0.3];
        }
        $class = $ranked[0];
        $second = isset($ranked[1]) ? $scores[$ranked[1]] : 0;

        return [$class, $anchors[$class], $top - $second >= 2 ? 0.9 : 0.6];
    }

    /**
     * @param  list<SmsToken>  $tokens
     * @return array{0: list<array{minor: int, currency: string, ambiguous: bool, excluded: bool, guessed: bool}>, 1: int|null, 2: float, 3: array<int, int>}
     */
    private function amounts(array $tokens, ?int $anchor): array
    {
        $amounts = [];
        $positions = [];
        $moneyAt = [];
        foreach ($tokens as $i => $token) {
            if ($token->kind !== SmsToken::MONEY) {
                continue;
            }
            $moneyAt[$i] = count($amounts);
            $positions[] = $i;
            $amounts[] = [
                'minor' => (int) $token->minor,
                'currency' => (string) $token->currency,
                'ambiguous' => $token->ambiguous,
                'excluded' => $this->inAmountContext($tokens, $i),
                'guessed' => false,
            ];
        }

        // Para birimi yazılmamışsa: kuruşlu sayılar düşük güvenle (TL varsayılır).
        if ($amounts === []) {
            foreach ($tokens as $i => $token) {
                if ($token->kind === SmsToken::NUMBER && ! $token->consumed && $token->minor !== null && preg_match('/[.,]\d{2}$/', $token->text) === 1) {
                    $moneyAt[$i] = count($amounts);
                    $positions[] = $i;
                    $amounts[] = ['minor' => $token->minor, 'currency' => 'TRY', 'ambiguous' => true, 'excluded' => $this->inAmountContext($tokens, $i), 'guessed' => true];
                }
            }
        }

        $chosen = null;
        $distance = PHP_INT_MAX;
        $eligible = 0;
        foreach ($amounts as $k => $amount) {
            if ($amount['excluded'] || $amount['minor'] === 0) {
                continue;
            }
            $eligible++;
            $d = $anchor === null ? $k : abs($positions[$k] - $anchor);
            if ($d < $distance) {
                $distance = $d;
                $chosen = $k;
            }
        }
        if ($chosen === null) {
            return [$amounts, null, 0.0, $moneyAt];
        }

        $confidence = $eligible === 1 ? 0.95 : 0.75;
        if ($amounts[$chosen]['ambiguous']) {
            $confidence -= 0.3;
        }
        if ($amounts[$chosen]['guessed']) {
            $confidence = 0.4;
        }

        return [$amounts, $chosen, $confidence, $moneyAt];
    }

    /** @param  list<SmsToken>  $tokens */
    private function inAmountContext(array $tokens, int $at): bool
    {
        $seen = 0;
        for ($i = $at - 1; $i >= 0 && $seen < self::CONTEXT_WINDOW; $i--) {
            $token = $tokens[$i];
            if ($token->kind === SmsToken::PUNCT || $token->consumed) {
                continue;
            }
            if ($token->kind === SmsToken::MONEY) {
                break;
            }
            if ($token->vocab === SmsVocabulary::CONTEXT) {
                return true;
            }
            if (! $token->inPhrase || $token->vocab !== null) {
                $seen++;
            }
        }
        $count = count($tokens);
        for ($i = $at + 1; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token->kind === SmsToken::PUNCT || $token->consumed) {
                continue;
            }

            return $token->vocab === SmsVocabulary::CONTEXT;
        }

        return false;
    }

    /**
     * İşyeri adayları: sözlük dışı, ad olmayan kelime grupları.
     *
     * @param  list<SmsToken>  $tokens
     * @return array{0: list<array{text: string, score: int}>, 1: array<int, int>} [gruplar, parça sırası → grup sırası]
     */
    private function groups(array $tokens, string $text): array
    {
        $groups = [];
        $members = [];
        $count = count($tokens);
        $i = 0;
        while ($i < $count) {
            if (! $this->isContent($tokens[$i]) || ! $tokens[$i]->isWord()) {
                $i++;

                continue;
            }
            $start = $i;
            $end = $i;
            $words = 0;
            $suffix = false;
            $j = $i;
            while ($j < $count) {
                $token = $tokens[$j];
                if ($this->isContent($token)) {
                    $end = $j;
                    $words += $token->isWord() ? 1 : 0;
                    $suffix = $suffix || $token->suffix;
                    $j++;

                    continue;
                }
                // Birleştirici noktalama yalnızca arkasından yine içerik geliyorsa grupta kalır.
                // Ödeme aracısı ayracı da birleştiricidir: "IYZICO*TRENDYOL", "GOOGLE *YOUTUBE".
                $joiner = ($token->kind === SmsToken::PUNCT && isset(self::GROUP_JOINERS[$token->text]))
                    || ($token->kind === SmsToken::MASK && ! $token->consumed && strlen($token->text) <= 2);
                if ($joiner && isset($tokens[$j + 1]) && $this->isContent($tokens[$j + 1])) {
                    $j++;

                    continue;
                }
                break;
            }

            $from = $tokens[$start]->start;
            $value = mb_substr($text, $from, $tokens[$end]->end - $from);
            $index = count($groups);
            for ($k = $start; $k <= $end; $k++) {
                $members[$k] = $index;
            }

            $hint = false;
            for ($k = $end + 1; $k < $count; $k++) {
                if ($tokens[$k]->kind === SmsToken::PUNCT) {
                    continue;
                }
                $hint = $tokens[$k]->phrase !== null && str_starts_with($tokens[$k]->phrase, 'isyeri');
                break;
            }
            $hasLetters = preg_match('/\p{L}/u', $value) === 1;
            $upper = $hasLetters && mb_strtoupper($value) === $value;

            $groups[] = [
                'text' => mb_substr($value, 0, self::MAX_MERCHANT),
                'score' => min($words, 4) + ($upper ? 2 : 0) + ($suffix ? 3 : 0) + ($hint ? 3 : 0),
            ];
            $i = $end + 1;
        }

        return [$groups, $members];
    }

    private function isContent(SmsToken $token): bool
    {
        if ($token->consumed || $token->inPhrase || $token->isName) {
            return false;
        }

        // Grup içindeki sayılar ("SHELL 1234") kelimeden sonra gelirse içeriktir; çağıran ilk parçayı kelime olarak arar.
        return $token->isWord() || ($token->kind === SmsToken::NUMBER && $token->minor !== null && ctype_digit($token->text));
    }

    /**
     * @param  list<array{text: string, score: int}>  $groups
     * @return array{0: int|null, 1: float}
     */
    private function merchant(array $groups): array
    {
        $chosen = null;
        foreach ($groups as $k => $group) {
            if ($chosen === null || $group['score'] > $groups[$chosen]['score']) {
                $chosen = $k;
            }
        }
        if ($chosen === null) {
            return [null, 0.0];
        }
        $score = $groups[$chosen]['score'];

        return [$chosen, $score >= 5 ? 0.9 : ($score >= 3 ? 0.7 : 0.5)];
    }

    /**
     * Kalıp dizisi: türler ve sözlük ifadeleri; değişken içerik yer tutucu.
     *
     * @param  list<SmsToken>  $tokens
     * @param  array<int, int>  $members  Parça sırası → işyeri grubu.
     * @param  array<int, int>  $moneyAt  Parça sırası → tutar sırası.
     */
    private function shape(array $tokens, array $members, array $moneyAt): string
    {
        $parts = [];
        $lastGroup = null;
        foreach ($tokens as $i => $token) {
            if (isset($members[$i])) {
                if ($members[$i] !== $lastGroup) {
                    $parts[] = 'G';
                    $lastGroup = $members[$i];
                }

                continue;
            }
            $lastGroup = null;
            if ($token->consumed || $token->kind === SmsToken::PUNCT || $token->kind === SmsToken::MASK) {
                continue;
            }
            if ($token->isName) {
                if (end($parts) !== 'N') {
                    $parts[] = 'N';
                }

                continue;
            }
            if ($token->inPhrase) {
                if ($token->vocab !== null) {
                    $parts[] = 'w:'.$token->phrase;
                }

                continue;
            }
            $parts[] = match ($token->kind) {
                SmsToken::MONEY => isset($moneyAt[$i]) ? 'M' : 'n',
                SmsToken::DATE => 'D',
                SmsToken::TIME => 'T',
                SmsToken::CARD => 'C',
                SmsToken::SYMBOL => 's',
                default => 'n',
            };
        }

        return implode(' ', $parts);
    }
}
