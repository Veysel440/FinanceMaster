<?php

namespace App\Domain\Card;

use App\Domain\Calendar\BusinessDays;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Kredi kartının ekstre döngüsü: her ay aynı gün hesap kesilir, son ödeme
 * kesimden belirli gün sonradır. Kesim günü 29–31 ise kısa ayda son gündür.
 *
 * Bir harcama, tarihi kesim günü dahil o güne kadar olan ekstreye girer:
 * kesim 15'i ise 15 Mart'taki harcama 15 Mart ekstresinde, 16 Mart'taki
 * 15 Nisan ekstresindedir.
 *
 * Ayar geçerlilik tarihlidir (ADR 0073): her kural, geçerli olduğu günden
 * sonraki kuralın gününe kadarki kesimleri belirler. Kesilmiş ekstreler ayar
 * değişince yerinde kalır. İlk kuraldan önceki günlerde de ilk kural geçerlidir.
 */
final readonly class StatementCycle
{
    /** Son ödemenin kesimden en çok uzaklığı: süre ve art arda gelen tatillerin payı. */
    private const MAX_REACH = CycleRule::MAX_DUE_DAYS + 15;

    /** Aynı kuralları taşıyan döngülerin ortak anahtarı (önbellek için). */
    public string $key;

    /** @param  list<CycleRule>  $rules  Geçerlilik gününe göre sıralı, en az bir kural. */
    public function __construct(private array $rules)
    {
        $previous = null;
        foreach ($rules as $rule) {
            if ($previous !== null && $rule->from <= $previous->from) {
                throw new InvalidArgumentException('Ekstre kuralları geçerlilik gününe göre sıralı olmalı.');
            }
            $previous = $rule;
        }
        if ($previous === null) {
            throw new InvalidArgumentException('En az bir ekstre kuralı gerekir.');
        }
        $this->key = implode('|', array_map(fn (CycleRule $r) => "{$r->from->toDateString()},{$r->statementDay},{$r->dueDays},{$r->shift->value}", $rules));
    }

    /** Ayarı hiç değişmemiş kart. */
    public static function fixed(int $statementDay, int $dueDays, DueShift $shift = DueShift::None): self
    {
        return new self([new CycleRule(CarbonImmutable::parse('2000-01-01'), $statementDay, $dueDays, $shift)]);
    }

    /** $date tarihindeki harcamanın gireceği ekstrenin kesim tarihi: o gün ya da sonraki ilk kesim. */
    public function closingFor(CarbonImmutable $date): CarbonImmutable
    {
        $date = $date->startOfDay();
        for ($i = $this->indexAt($date); ; $i++) {
            $closing = $this->rules[$i]->closingInMonthOf($date);
            if ($closing < $date) {
                $closing = $this->rules[$i]->closingInMonthOf($date->startOfMonth()->addMonth());
            }
            $next = $this->rules[$i + 1] ?? null;
            if ($next === null || $closing < $next->from) {
                return $closing;
            }
            $date = $next->from;
        }
    }

    /** $today itibarıyla kesilmiş son ekstrenin tarihi (bugün kesim günüyse bir öncekisi). */
    public function lastClosing(CarbonImmutable $today): CarbonImmutable
    {
        $before = $today->startOfDay();
        for ($i = $this->indexAt($before->subDay()); ; $i--) {
            $closing = $this->rules[$i]->closingInMonthOf($before);
            if ($closing >= $before) {
                $closing = $this->rules[$i]->closingInMonthOf($before->startOfMonth()->subMonth());
            }
            if ($i === 0 || $closing >= $this->rules[$i]->from) {
                return $closing;
            }
            $before = $this->rules[$i]->from;
        }
    }

    public function nextClosing(CarbonImmutable $closing): CarbonImmutable
    {
        return $this->closingFor($closing->addDay());
    }

    public function dueFor(CarbonImmutable $closing): CarbonImmutable
    {
        $rule = $this->ruleAt($closing);
        $due = $closing->addDays($rule->dueDays);

        return $rule->shift === DueShift::After ? BusinessDays::onOrAfter($due) : $due;
    }

    /** Kesim tarihi $closing olan dönemin ilk günü. */
    public function periodStart(CarbonImmutable $closing): CarbonImmutable
    {
        return $this->lastClosing($closing)->addDay();
    }

    /** O gün geçerli kural. */
    public function ruleAt(CarbonImmutable $date): CycleRule
    {
        return $this->rules[$this->indexAt($date)];
    }

    /**
     * Son ödeme günü $from–$to (dahil) arasına düşen kesimler, eskiden yeniye.
     *
     * @return list<CarbonImmutable>
     */
    public function closingsDueBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $closings = [];
        for ($closing = $this->closingFor($from->subDays(self::MAX_REACH)); $closing < $to; $closing = $this->nextClosing($closing)) {
            $due = $this->dueFor($closing);
            if ($due >= $from && $due <= $to) {
                $closings[] = $closing;
            }
        }

        return $closings;
    }

    private function indexAt(CarbonImmutable $date): int
    {
        for ($i = count($this->rules) - 1; $i > 0; $i--) {
            if ($this->rules[$i]->from <= $date) {
                return $i;
            }
        }

        return 0;
    }
}
