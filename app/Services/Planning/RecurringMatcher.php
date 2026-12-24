<?php

namespace App\Services\Planning;

use App\Services\Categorization\CategorySuggester;

/**
 * Bankadan gelen satırı (ekstre, SMS) düzenli kuralın yazdığı kayıtla eşleştirir
 * (ADR 0053). Kural sabit günde sabit tutar yazar; banka birkaç gün sonra ya da
 * zamlı tutarla çekebilir. Her kayıt en çok bir satırı karşılar; en iyi eşleşme:
 *
 * 1. işyeri ve tutar aynı (±DAYS gün): kesin,
 * 2. işyeri aynı, tutar farklı (en çok MAX_RATIO kat): kullanıcıya sorulur,
 * 3. yalnızca tutar aynı (±SAME_AMOUNT_DAYS gün; ör. "Kira" ile ev sahibinin adı): belirsiz.
 *
 * Tutarı değişen faturada (`varies`) tutar bir tahmindir: yalnızca işyerine bakılır, kat sınırı yoktur.
 */
final class RecurringMatcher
{
    public const DAYS = 5;

    private const SAME_AMOUNT_DAYS = 3;

    private const MAX_RATIO = 3;

    /** İşyerini belirlemeyen sözcükler (CategorySuggester::normalize biçiminde). */
    private const GENERIC = [
        'pos', 'harcama', 'isyeri', 'odeme', 'odemesi', 'alisveris', 'sanal', 'kart', 'internet', 'mobil', 'otomatik', 'talimat', 'talimati',
        'fatura', 'faturasi', 'abonelik', 'aboneligi', 'uyelik', 'uyeligi', 'aylik', 'yillik', 'ucret', 'ucreti', 'taksit', 'taksidi',
        'havale', 'eft', 'fast', 'com', 'net', 'org', 'www', 'ltd', 'sti', 'tic', 'san', 'turk', 'turkiye', 'banka', 'bankasi',
        'istanbul', 'ankara', 'izmir', 'online', 'payment', 'subscription', 'bill', 'monthly', 'yearly', 'the',
    ];

    /**
     * @param  array<int, array{account_id: int, type: string, date: string, minor: int, texts: list<string|null>}>  $lines
     * @param  array<int, array{account_id: int, type: string, date: string, minor: int, text: string|null, varies?: bool}>  $records
     * @return array<int, array{record: int, same_amount: bool, uncertain: bool}> Satır → kayıt.
     */
    public static function match(array $lines, array $records): array
    {
        // Çift sayısı büyüyebilir (2.000 satır × 300 kural): gün ve sözcükler bir kez hesaplanır.
        $day = fn (string $date): int => intdiv((int) strtotime($date.' UTC'), 86400);
        foreach ($records as $r => $record) {
            $records[$r] = [...$record, 'day' => $day($record['date']), 'name' => self::name($record['text'])];
        }
        $pairs = [];
        foreach ($lines as $l => $line) {
            $lineDay = $day($line['date']);
            $names = array_map(self::name(...), $line['texts']);
            foreach ($records as $r => $record) {
                $days = abs($lineDay - $record['day']);
                if ($days > self::DAYS || $line['account_id'] !== $record['account_id'] || $line['type'] !== $record['type']) {
                    continue;
                }
                $difference = abs($line['minor'] - $record['minor']);
                $varies = $record['varies'] ?? false;
                $near = $varies || self::nearAmount($line['minor'], $record['minor']);
                $sameName = $near && array_any($names, fn (array $name) => self::sameName($name, $record['name']));
                $rank = match (true) {
                    $sameName => $difference === 0 ? 0 : 1,
                    ! $varies && $difference === 0 && $days <= self::SAME_AMOUNT_DAYS => 2,
                    default => null,
                };
                if ($rank !== null) {
                    $pairs[] = [$rank, $days, $difference, $l, $r];
                }
            }
        }
        sort($pairs);

        $matches = $used = [];
        foreach ($pairs as [$rank, , , $l, $r]) {
            if (! isset($matches[$l]) && ! isset($used[$r])) {
                $matches[$l] = ['record' => $r, 'same_amount' => $rank !== 1, 'uncertain' => $rank !== 0];
                $used[$r] = true;
            }
        }

        return $matches;
    }

    /** İki açıklama aynı işyerini mi anlatıyor? */
    public static function sameText(?string $a, ?string $b): bool
    {
        return self::sameName(self::name($a), self::name($b));
    }

    /** Tutarlar aynı ödemenin eski ve zamlı hâli olacak kadar yakın mı? */
    public static function nearAmount(int $a, int $b): bool
    {
        return max($a, $b) <= self::MAX_RATIO * min($a, $b);
    }

    /**
     * "netflix" ~ "netflix com amsterdam", "turk telekom" ~ "turktelekom"; genel sözcükler sayılmaz.
     *
     * @param  array{text: string, joined: string, words: list<string>}  $a
     * @param  array{text: string, joined: string, words: list<string>}  $b
     */
    private static function sameName(array $a, array $b): bool
    {
        if ($a['words'] === [] || $b['words'] === []) {
            // "Su faturası" gibi yalnız kısa ve genel sözcüklü ad bütün olarak aranır ("su faturasi iski"); tek sözcük ("fatura") yetmez.
            $phrase = fn (string $needle, string $text): bool => str_contains($needle, ' ') && str_contains(" {$text} ", " {$needle} ");

            return ($a['text'] !== '' && $a['text'] === $b['text'])
                || ($a['words'] === [] && $phrase($a['text'], $b['text'])) || ($b['words'] === [] && $phrase($b['text'], $a['text']));
        }
        // Bankalar adı birleşik ya da ekli yazabilir; kısa sözcükte rastlantı olur.
        $within = fn (array $words, string $text): bool => array_any($words, fn (string $w) => strlen($w) >= 6 && str_contains($text, $w));

        return array_intersect($a['words'], $b['words']) !== [] || $within($a['words'], $b['joined']) || $within($b['words'], $a['joined']);
    }

    /** @return array{text: string, joined: string, words: list<string>} */
    private static function name(?string $description): array
    {
        $text = CategorySuggester::normalize($description);

        return [
            'text' => $text,
            'joined' => str_replace(' ', '', $text),
            'words' => array_values(array_filter(explode(' ', $text), fn (string $w) => strlen($w) >= 3 && ! in_array($w, self::GENERIC, true))),
        ];
    }
}
