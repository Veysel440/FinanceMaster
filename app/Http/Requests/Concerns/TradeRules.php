<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Market\DecimalText;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Services\Portfolio\TradeTransfers;
use Closure;

/** Alış ve satış alanlarının ortak kuralları: altın, döviz (ADR 0040) ve hisse (ADR 0078). */
trait TradeRules
{
    use MoneyRules;

    public const EARLIEST = '2000-01-01';

    /** Bir kaydın en büyük tutarı (MoneyRules::MAX_AMOUNT), kuruş. */
    protected const MAX_MINOR = 99_999_999_999;

    protected function scaled(string $field): int
    {
        return (int) DecimalText::toScaled((string) $this->input($field), 4);
    }

    protected function feeMinor(): int
    {
        return $this->filled('fee') ? Money::parseMinor((string) $this->input('fee')) : 0;
    }

    protected function positive(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (DecimalText::toScaled($value, 4) < 1) {
                $fail(__('portfolio.error.positive'));
            }
        };
    }

    /**
     * Kullanıcının TL hesabı (kart değil). Düzenlemede, kayda zaten bağlı hesap
     * arşivlenmiş olsa da seçili kalabilir; para kısmı değişirse servis reddeder.
     *
     * @param  Closure(): (int|null)  $linked  Düzenlenen kaydın hesabı.
     */
    protected function ownTlAccount(Closure $linked): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($linked) {
            $account = Account::where('user_id', $this->user()->id)->whereKey((int) $value)->first();
            if ($account === null || ! TradeTransfers::accepts($account) || ($account->isArchived() && $linked() !== $account->id)) {
                $fail(__('portfolio.error.account'));
            }
        };
    }
}
