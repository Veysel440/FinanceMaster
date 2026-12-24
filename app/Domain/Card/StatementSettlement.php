<?php

namespace App\Domain\Card;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Kart ödemelerinin borçlara dağıtımı (ADR 0069): her alacak en eski borçtan
 * başlayarak düşer. Sıra: önceki dönemlerden devreden borç, ekstreler
 * (eskiden yeniye), açık dönem. Artan tutar kartın artı bakiyesidir.
 *
 * Kart borcu = devreden + ekstre kalanları + açık dönem − artı bakiye.
 *
 * Bir hareket ya borçlandırır ya alacaktır, ikisi birden olamaz: iade ve ters
 * kayıt borçlandırılan tutarı küçültmez, yalnızca alacağa eklenir.
 */
final readonly class StatementSettlement
{
    /** @param  list<StatementBalance>  $statements  Eskiden yeniye. */
    private function __construct(
        /** İlk ekstreden önceki borçtan kalan. Ekstresi bilinmez; vadesi gelmiş sayılır. */
        public int $openingRemaining,
        public array $statements,
        public int $openRemaining,
        public int $creditSurplus,
    ) {}

    /**
     * @param  int  $openingDebt  İlk ekstre döneminden önceki borç.
     * @param  list<array{closing: CarbonImmutable, due: CarbonImmutable, charged: int}>  $statements  Eskiden yeniye; iade düşülmemiş.
     * @param  int  $openCharged  Açık dönemde borçlandırılan; iade düşülmemiş.
     * @param  int  $credits  Aynı süredeki bütün ödeme ve iadeler.
     */
    public static function settle(int $openingDebt, array $statements, int $openCharged, int $credits): self
    {
        $take = function (int $charged) use (&$credits): int {
            if ($charged < 0) {
                throw new InvalidArgumentException('Borçlandırılan tutar eksi olamaz; iade alacağa yazılır.');
            }
            $covered = min($charged, $credits);
            $credits -= $covered;

            return $charged - $covered;
        };
        if ($credits < 0) {
            throw new InvalidArgumentException('Alacak toplamı eksi olamaz.');
        }

        $opening = $take($openingDebt);
        $balances = [];
        $previous = null;
        foreach ($statements as $s) {
            if ($previous !== null && $s['closing']->lessThanOrEqualTo($previous)) {
                throw new InvalidArgumentException('Ekstreler eskiden yeniye sıralı olmalı.');
            }
            $previous = $s['closing'];
            $balances[] = new StatementBalance($s['closing'], $s['due'], $s['charged'], $take($s['charged']));
        }

        return new self($opening, $balances, $take($openCharged), $credits);
    }

    /** Kartın borcu; artı bakiyede eksidir. */
    public function debt(): int
    {
        return $this->openingRemaining + array_sum(array_map(fn (StatementBalance $s) => $s->remaining, $this->statements)) + $this->openRemaining - $this->creditSurplus;
    }

    public function remainingFor(CarbonImmutable $closing): int
    {
        foreach ($this->statements as $s) {
            if ($s->closingOn->equalTo($closing)) {
                return $s->remaining;
            }
        }

        return 0;
    }
}
