<?php

namespace App\Http\Requests\Planning;

use App\Domain\Money\Currency;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\PlanningAccountRules;
use App\Models\EmergencyFundSetting;
use App\Models\PortfolioTrade;
use App\Models\StockTrade;
use App\Services\Stocks\StockPortfolio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Acil durum fonu tercihleri. Gönderilmeyen alan değişmez. */
class UpdateEmergencyFundRequest extends FormRequest
{
    use MoneyRules;
    use PlanningAccountRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', Rule::in(Currency::codes())],
            /** Fonun kaç aylık gideri karşılaması isteniyor? */
            'target_months' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.EmergencyFundSetting::MAX_MONTHS],
            /** Aylık zorunlu gider; null ise kayıtlardan hesaplanır. */
            'monthly_expense' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.self::MAX_AMOUNT],
            /** Her ay eklenecek tutar; null ise otomatik birikim planlarından. */
            'monthly_contribution' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Uygulamada hesabı olmayan, hemen kullanılabilecek birikim. */
            'other_savings' => ['sometimes', 'nullable', ...$this->nonNegativeAmount()],
            /** Fonun durduğu hesaplar; boş liste varsayılana (birikim hesapları) döner. */
            'account_ids' => ['sometimes', 'array', 'max:100'],
            'account_ids.*' => $this->planningAccount(),
            /** Fona sayılacak portföy varlıkları (yalnızca TRY): "gold" gibi sembol ya da hissede "stock:12"; fiyatları yaklaşıktır. */
            'assets' => ['sometimes', 'array', 'max:500'],
            'assets.*' => ['string', 'distinct', $this->ownAsset()],
        ];
    }

    /** Yalnızca kullanıcının kaydı olan varlık seçilebilir. */
    private function ownAsset(): \Closure
    {
        $own = null;

        return function (string $attribute, mixed $value, \Closure $fail) use (&$own): void {
            $id = $this->user()->id;
            $own ??= [
                ...PortfolioTrade::where('user_id', $id)->toBase()->distinct()->pluck('symbol')->all(),
                ...StockTrade::where('user_id', $id)->toBase()->distinct()->pluck('stock_id')->map(fn (mixed $stock) => StockPortfolio::symbol((int) $stock))->all(),
            ];
            if (! in_array($value, $own, true)) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
