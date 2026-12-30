<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Debt\PayoffRequest;
use Illuminate\Http\Request;

/**
 * "Fazladan ödersem?" denemesi (ADR 0043). Veritabanına yazılmaz; tutarlar
 * adreste görünmesin diye son deneme oturumda durur (ADR 0042 ile aynı yol).
 *
 * @phpstan-type Stored array{currency: string, monthly: int, once: int}
 */
class TryPayoffForm extends PayoffRequest
{
    use NormalizesLocalAmounts;

    private const SESSION_KEY = 'payoff_trial';

    protected function localAmountFields(): array
    {
        return ['monthly', 'once'];
    }

    public function remember(): void
    {
        $this->session()->put(self::SESSION_KEY, [
            'currency' => (string) $this->validated('currency'), 'monthly' => $this->minor('monthly'), 'once' => $this->minor('once'),
        ]);
    }

    /** @return Stored|null */
    public static function stored(Request $request): ?array
    {
        return $request->session()->get(self::SESSION_KEY);
    }
}
