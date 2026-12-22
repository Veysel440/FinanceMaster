<?php

namespace App\Http\Requests\Web;

use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use App\Http\Requests\Budget\SaveBudgetRolloverRequest;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use Illuminate\Validation\Rule;

/** Devir formu (ADR 0041). "none" kuralı kaldırır; öteki alanlar o zaman okunmaz. */
class UpdateBudgetRolloverForm extends SaveBudgetRolloverRequest
{
    use NormalizesLocalAmounts;

    public const NONE = 'none';

    protected $errorBag = 'rollover';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = parent::rules();

        return [
            'mode' => ['required', 'string', Rule::in([self::NONE, ...array_column(RolloverMode::cases(), 'value')])],
            'cap' => ['exclude_if:mode,'.self::NONE, ...$rules['cap']],
            'starts' => ['exclude_if:mode,'.self::NONE, ...$rules['starts']],
        ];
    }

    public function rollover(): ?RolloverRule
    {
        return $this->validated('mode') === self::NONE ? null : parent::rollover();
    }

    /** Hatalı form yeniden açılınca sayfa devir bölümüne iner; dar ekranda o bölüm aşağıdadır. */
    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#devir';
    }

    protected function localAmountFields(): array
    {
        return ['cap'];
    }
}
