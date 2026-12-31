<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Rent\TryRentRequest;
use Illuminate\Http\Request;

/**
 * İstenen kira formu: API kuralları, yerel tutar yazımıyla. Tutarlar adreste görünmesin diye
 * kira başına son deneme oturumda durur (ADR 0042 ile aynı yol).
 *
 * @phpstan-import-type Trial from TryRentRequest
 */
class TryRentForm extends TryRentRequest
{
    use NormalizesLocalAmounts;

    private const SESSION_KEY = 'rent_trials';

    public static function bag(int $rentId): string
    {
        return 'kira-'.$rentId;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Sayfada her kiranın ayrı formu var: hata yalnızca gönderilende görünür.
        $this->errorBag = self::bag((int) $this->route('rent'));

        return parent::rules();
    }

    public function remember(int $rentId): void
    {
        $this->session()->put(self::SESSION_KEY.'.'.$rentId, $this->trial());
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
