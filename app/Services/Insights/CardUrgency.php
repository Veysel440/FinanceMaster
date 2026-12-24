<?php

namespace App\Services\Insights;

use App\Domain\Money\MoneyAllocator;

/**
 * Kartların ödeme aciliyeti ve limit çubuğunun bölümleri.
 *
 * Sıra: önceki dönemlerden gecikmiş borcu olan kartlar, (1) kalanı olan ekstreler, son ödemeye kalan güne göre azdan çoğa
 * (gecikmişler eksi gün olduğu için en önde), (2) ödenmiş ya da kesim günü
 * olmayan kartlar borca göre büyükten küçüğe; eşitlikte kimliğe göre
 * (kararlı). Böylece sayfanın ilk kartı her zaman ilk ödenmesi
 * gereken karttır.
 */
final class CardUrgency
{
    /**
     * @param  list<array<string, mixed>>  $cards  CardOverview::forUser()['cards']
     * @return list<array<string, mixed>> Her karta 'urgency' (late|due|calm) eklenmiş, sıralı.
     */
    public static function rank(array $cards): array
    {
        foreach ($cards as &$card) {
            $s = $card['last_statement'] ?? null;
            $open = $s !== null && $s['remaining_minor'] > 0;
            $pastDue = $card['past_due'] ?? false;
            $card['urgency'] = match (true) {
                $pastDue || ($open && $s['days_left'] < 0) => 'late',
                $open => 'due',
                default => 'calm',
            };
            // Gecikmişin kalan günü eksidir: kalan güne göre sıralamak onu zaten öne alır.
            $card['_key'] = $pastDue ? [0, PHP_INT_MIN, -$card['debt_minor']] : ($open ? [0, $s['days_left'], 0] : [1, 0, -$card['debt_minor']]);
        }
        unset($card);

        usort($cards, fn ($a, $b) => [$a['_key'], $a['account_id']] <=> [$b['_key'], $b['account_id']]);

        return array_map(function (array $c) {
            unset($c['_key']);

            return $c;
        }, $cards);
    }

    /**
     * Limit çubuğu: borç, bekleyen taksit ve kullanılabilir kısmın yüzdeleri.
     * En büyük kalan yöntemiyle toplam tam 100 olur (yuvarlamadan boşluk ya da
     * taşma olmaz). Limit aşılmışsa ölçek borç + taksittir; kullanılabilir 0.
     *
     * @return array{debt: int, pending: int, available: int}
     */
    public static function segments(int $debt, int $pending, int $limit): array
    {
        $debt = max(0, $debt);
        $pending = max(0, $pending);
        $available = max(0, $limit - $debt - $pending);
        if ($debt + $pending + $available === 0) {
            return ['debt' => 0, 'pending' => 0, 'available' => 100];
        }

        [$debt, $pending, $available] = MoneyAllocator::split(100, [$debt, $pending, $available]);

        return ['debt' => $debt, 'pending' => $pending, 'available' => $available];
    }
}
