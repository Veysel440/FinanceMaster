<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Rent\SaveRentTotalRequest;

/** Yıllık kira toplamı formu: API kuralları, yerel tutar yazımıyla. */
class SaveRentTotalForm extends SaveRentTotalRequest
{
    use NormalizesLocalAmounts;

    /** Aynı sayfada her evin ayrı formu vardır; hata yalnızca kendi formunda görünür. */
    public static function bag(int $homeId): string
    {
        return 'ev-'.$homeId;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $this->errorBag = self::bag((int) $this->route('home'));

        return parent::rules();
    }

    protected function localAmountFields(): array
    {
        return ['total'];
    }
}
