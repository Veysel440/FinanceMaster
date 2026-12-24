<?php

namespace App\Http\Resources\Expense;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Insights\SpendingProfile;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array<string, mixed> $resource */
class ExpenseClassificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray($request): array
    {
        ['currency' => $code, 'window' => $w, 'compared' => $compared, 'chosen' => $chosen, 'categories' => $categories] = $this->resource;
        $currency = Currency::from($code);
        $money = fn (int $minor) => Money::ofMinor($minor, $currency)->toDecimal();
        $now = $compared['current'];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $code,
            /** @var array{from: string, to: string, previous_from: string, previous_to: string} */
            'period' => ['from' => $w['start']->toDateString(), 'to' => $w['end']->toDateString(), 'previous_from' => $w['prevStart']->toDateString(), 'previous_to' => $w['prevEnd']->toDateString()],
            /** @var string */
            'income' => $money($now['income']),
            /** @var string */
            'expense' => $money($now['expense']),
            /**
             * Dönemde ödenen kredi anaparası: gider değildir, nakit yükümlülüğüdür.
             *
             * @var string
             */
            'loan_principal' => $money($now['principal']),
            /**
             * Anahtarlar: mandatory, optional, fixed, variable, unclassified. Yüzdeler tam sayıdır;
             * gider ya da gelir yoksa null.
             *
             * @var array<string, array{amount: string, previous_amount: string, expense_percent: int|null, income_percent: int|null, change_percent: int|null}>
             */
            'groups' => array_map(fn (array $g) => [
                'amount' => $money($g['minor']), 'previous_amount' => $money($g['previous']),
                'expense_percent' => $g['share'], 'income_percent' => $g['of_income'], 'change_percent' => $g['change'],
            ], SpendingProfile::groups($compared)),
            /**
             * Dört sınıf ve unclassified.
             *
             * @var array<string, string>
             */
            'classes' => array_map($money, $now['classes']),
            /** @var list<array{category_id: int, category: string, expense_class: string|null, suggested: string|null, amount: string}> */
            'categories' => $categories->map(fn ($c) => [
                'category_id' => (int) $c->id,
                'category' => $c->name,
                'expense_class' => $chosen[$c->id] ?? null,
                'suggested' => ExpenseClasses::suggest($c->name)?->value,
                'amount' => $money($now['categories'][$c->id] ?? 0),
            ])->values()->all(),
        ];
    }
}
