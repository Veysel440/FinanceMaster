<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Recurring\PayOccurrenceRequest;

/** Bekleyen fatura formu: API kuralları, yerel tutar yazımıyla. */
class PayOccurrenceForm extends PayOccurrenceRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Sayfada her bekleyenin ayrı formu var: hata yalnızca gönderilende görünür.
        $this->errorBag = self::bag((int) $this->route('recurring_rule'), (string) $this->route('date'));

        return parent::rules();
    }

    public static function bag(int $ruleId, string $dueOn): string
    {
        return 'bekleyen-'.$ruleId.'-'.$dueOn;
    }
}
