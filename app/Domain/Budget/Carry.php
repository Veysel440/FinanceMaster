<?php

namespace App\Domain\Budget;

/** Bir bütçeye önceki dönemlerden gelen tutar ve nereden geldiği (ADR 0041). */
final readonly class Carry
{
    /**
     * @param  int  $minor  Eklenen (+) ya da düşülen (−) kuruş.
     * @param  bool  $provisional  Önceki dönem henüz kapanmadı; tutar değişebilir.
     * @param  array<string, array{limit: int, carried: int, spent: int, next: int}>  $steps  Kesintisiz önceki dönemler, eskiden yeniye.
     */
    public function __construct(public RolloverRule $rule, public int $minor, public bool $provisional, public array $steps) {}
}
