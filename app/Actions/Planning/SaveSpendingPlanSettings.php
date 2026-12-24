<?php

namespace App\Actions\Planning;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\SpendingPlanSetting;
use App\Services\Planning\PlanningAccounts;
use Illuminate\Support\Facades\DB;

/** Harcama planı tercihlerini kaydeder (ADR 0059); yalnızca gönderilen alanlar değişir. */
final class SaveSpendingPlanSettings
{
    public function __construct(private PlanningAccounts $accounts) {}

    /** @param  array<string, mixed>  $data  UpdateSpendingPlanRequest'ten geçmiş. */
    public function handle(int $userId, array $data): void
    {
        $currency = Currency::from($data['currency']);
        $values = [];
        if (isset($data['source'])) {
            // Kaynağa ait olmayan eski seçim saklanmaz.
            $values = [
                'source' => $data['source'],
                'payday' => $data['payday'] ?? null,
                'recurring_rule_id' => $data['recurring_rule_id'] ?? null,
                'period_days' => $data['period_days'] ?? null,
            ];
        }
        foreach (['reserve' => 'reserve_minor', 'savings' => 'savings_minor'] as $field => $column) {
            if (array_key_exists($field, $data)) {
                $values[$column] = $data[$field] === null ? null : Money::of($data[$field], $currency)->minor;
            }
        }

        DB::transaction(function () use ($userId, $currency, $values, $data) {
            SpendingPlanSetting::updateOrCreate(['user_id' => $userId, 'currency' => $currency->value], $values);
            if (isset($data['account_ids'])) {
                $this->accounts->save($userId, PlanningAccounts::SPENDING, $currency->value, array_map(intval(...), array_values($data['account_ids'])));
            }
        });
    }
}
