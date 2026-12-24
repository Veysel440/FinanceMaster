<?php

namespace App\Services\Planning\Scenarios;

/** Senaryodaki bir değişikliğin türü ve hangi alanları taşıdığı. */
enum ChangeKind: string
{
    case OnceOut = 'once_out';
    case OnceIn = 'once_in';
    case MonthlyOut = 'monthly_out';
    case MonthlyIn = 'monthly_in';
    /** Harcanabilir paradan ayrılan aylık birikim (ADR 0064). */
    case MonthlySave = 'monthly_save';
    case RuleAmount = 'rule_amount';
    case RulePercent = 'rule_percent';
    case RuleStop = 'rule_stop';
    case Spending = 'spending';

    /** Yeni para hareketinin yönü; var olanı değiştiren türlerde 0. */
    public function sign(): int
    {
        return match ($this) {
            self::OnceIn, self::MonthlyIn => 1,
            self::OnceOut, self::MonthlyOut, self::MonthlySave => -1,
            default => 0,
        };
    }

    public function isOnce(): bool
    {
        return $this === self::OnceOut || $this === self::OnceIn;
    }

    public function needsRule(): bool
    {
        return in_array($this, [self::RuleAmount, self::RulePercent, self::RuleStop], true);
    }

    public function needsAmount(): bool
    {
        return $this->sign() !== 0 || $this === self::RuleAmount;
    }

    public function needsPercent(): bool
    {
        return $this === self::RulePercent || $this === self::Spending;
    }

    /**
     * Ölçütü sağlayan türlerin değerleri (doğrulama kuralları ve form için).
     *
     * @param  callable(self): bool  $test
     * @return list<string>
     */
    public static function where(callable $test): array
    {
        return array_values(array_map(fn (self $k) => $k->value, array_filter(self::cases(), $test)));
    }
}
