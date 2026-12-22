<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Card\TryInstallmentRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Support\BusinessDate;
use Illuminate\Http\Request;

/**
 * Taksit denemesi formu (ADR 0042): API kuralları, yerel tutar yazımıyla.
 * Tutarlar adreste görünmesin ve sayfa yenilenebilsin diye son deneme oturumda durur.
 *
 * @phpstan-import-type Trial from TryInstallmentRequest
 */
class TryInstallmentForm extends TryInstallmentRequest
{
    use NormalizesLocalAmounts;

    private const SESSION_KEY = 'installment_trial';

    protected function localAmountFields(): array
    {
        return ['amount', 'cash_price'];
    }

    /** Doğrulanmış denemeyi oturuma yazar. */
    public function remember(): void
    {
        $this->session()->put(self::SESSION_KEY, $this->trial());
    }

    /**
     * Son deneme. Dünden kalan bir alışveriş günü bugüne çekilir.
     *
     * @return Trial|null
     */
    public static function stored(Request $request): ?array
    {
        $trial = $request->session()->get(self::SESSION_KEY);

        return $trial === null ? null : [...$trial, 'date' => max($trial['date'], BusinessDate::todayString())];
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
