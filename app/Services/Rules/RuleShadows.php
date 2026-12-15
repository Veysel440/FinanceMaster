<?php

namespace App\Services\Rules;

use App\Models\TransactionRule;

/**
 * Gölgede kalan kurallar: önce denenen bir kural, sonraki kuralın uyacağı her
 * kayda zaten uyuyorsa sonraki kural hiçbir zaman kazanamaz. Örnek: sıra 10
 * "migros içerir" → Market varken sıra 20 "migros sanal içerir" → Online
 * alışveriş hiç çalışmaz; kullanıcıya özel kuralı öne alması söylenir.
 *
 * A, B'yi gölgeler ⇔ A, B'den önce denenir ve B'nin her eşleşmesi A'nın da
 * eşleşmesidir:
 *  - metin: A "içerir" ise B'nin kalıbı A'nın kalıbını bütün kelime olarak
 *    içermeli (B hangi biçimde olursa olsun, B'ye uyan açıklama B'nin kalıbını
 *    içerir); A "ile başlar" ise B "ile başlar" ya da "aynısı" olmalı ve B'nin
 *    kalıbı A'nınkiyle başlamalı; A "aynısı" ise B de aynı metinle "aynısı";
 *  - tür ve hesap: A'da boş ya da B'ninkiyle aynı;
 *  - tutar: A'da tutar koşulu yok ya da aynı birimde B'nin aralığı A'nınkinin
 *    içinde (B'de açık uç varken A'da kapalı uç varsa içinde değildir).
 *
 * Yalnızca açık kurallar; en çok 200 kural için n²/2 karşılaştırma, her biri
 * önceden normalleştirilmiş kalıplarla birkaç dizgi işlemi.
 */
final class RuleShadows
{
    /**
     * @param  iterable<TransactionRule>  $rules  Denenme sırasıyla (öncelik, sonra kimlik).
     * @return array<int, TransactionRule> Gölgelenen kural kimliği → onu gölgeleyen ilk kural.
     */
    public static function find(iterable $rules): array
    {
        $active = [];
        foreach ($rules as $rule) {
            if ($rule->is_active && ($pattern = $rule->normalizedPattern()) !== '') {
                $active[] = [$rule, $pattern];
            }
        }

        $shadowed = [];
        foreach ($active as $j => [$b, $pb]) {
            for ($i = 0; $i < $j; $i++) {
                [$a, $pa] = $active[$i];
                if (self::covers($a, $pa, $b, $pb)) {
                    $shadowed[$b->id] = $a;
                    break;
                }
            }
        }

        return $shadowed;
    }

    private static function covers(TransactionRule $a, string $pa, TransactionRule $b, string $pb): bool
    {
        $text = match ($a->match_type) {
            TransactionRule::EQUALS => $b->match_type === TransactionRule::EQUALS && $pa === $pb,
            TransactionRule::STARTS_WITH => $b->match_type !== TransactionRule::CONTAINS
                && TransactionRule::textMatches(TransactionRule::STARTS_WITH, $pa, $pb),
            default => TransactionRule::textMatches(TransactionRule::CONTAINS, $pa, $pb),
        };
        if (! $text) {
            return false;
        }
        if ($a->type !== null && $a->type !== $b->type) {
            return false;
        }
        if ($a->account_id !== null && $a->account_id !== $b->account_id) {
            return false;
        }
        if (! $a->hasAmountCondition()) {
            return true;
        }
        if (! $b->hasAmountCondition() || $a->currency !== $b->currency) {
            return false;
        }

        $minOk = $a->amount_min_minor === null || ($b->amount_min_minor !== null && $b->amount_min_minor >= $a->amount_min_minor);
        $maxOk = $a->amount_max_minor === null || ($b->amount_max_minor !== null && $b->amount_max_minor <= $a->amount_max_minor);

        return $minOk && $maxOk;
    }
}
