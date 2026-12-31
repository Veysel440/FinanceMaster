<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * İstenen kirayı dener (ADR 0085). Veritabanına yazılmaz; tutarlar adreste görünmesin diye
 * kira başına son deneme oturumda durur (ADR 0042 ile aynı yol).
 *
 * @phpstan-type Trial array{rent: int|null, asked: int|null, rate: int|null}
 */
class TryRentForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    private const SESSION_KEY = 'rent_trials';

    public static function bag(int $rentId): string
    {
        return 'kira-'.$rentId;
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Sayfada her kiranın ayrı formu var: hata yalnızca gönderilende görünür.
        $this->errorBag = self::bag((int) $this->route('rent'));
        $amount = ['nullable', ...array_slice($this->positiveAmount(), 1)];

        return [
            'rent' => $amount,
            'asked' => $amount,
            /** Resmî oran yüklü değilse elle yazılır, yüzde: "31,13". */
            'rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return ['rent' => __('rent.try.rent'), 'asked' => __('rent.try.asked'), 'rate' => __('rent.try.rate')];
    }

    public function remember(int $rentId): void
    {
        // İki ondalıklı yüzde, kuruş gibi: "31,13" → 3113.
        $this->session()->put(self::SESSION_KEY.'.'.$rentId, array_map(
            fn (string $key) => $this->filled($key) ? Money::parseMinor((string) $this->validated($key)) : null,
            ['rent' => 'rent', 'asked' => 'asked', 'rate' => 'rate'],
        ));
    }

    /** Onaylanan deneme kapanır; elle yazılan oran kalır. */
    public static function settle(Request $request, int $rentId): void
    {
        $trial = self::stored($request)[$rentId] ?? null;
        if ($trial !== null) {
            $request->session()->put(self::SESSION_KEY.'.'.$rentId, ['rent' => null, 'asked' => null, 'rate' => $trial['rate']]);
        }
    }

    /** @return array<int, Trial> */
    public static function stored(Request $request): array
    {
        return $request->session()->get(self::SESSION_KEY, []);
    }

    protected function localAmountFields(): array
    {
        return ['rent', 'asked', 'rate'];
    }
}
