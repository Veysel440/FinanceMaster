<?php

namespace App\Actions\Planning;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\EmergencyFundSetting;
use App\Services\Planning\PlanningAccounts;
use Illuminate\Support\Facades\DB;

/** Acil durum fonu tercihlerini kaydeder (ADR 0060); yalnızca gönderilen alanlar değişir. */
final class SaveEmergencyFundSettings
{
    private const AMOUNTS = ['monthly_expense' => 'expense_minor', 'monthly_contribution' => 'monthly_minor', 'other_savings' => 'extra_minor'];

    public function __construct(private PlanningAccounts $accounts) {}

    /** @param  array<string, mixed>  $data  UpdateEmergencyFundRequest'ten geçmiş. */
    public function handle(int $userId, array $data): void
    {
        $currency = Currency::from($data['currency']);
        $values = array_intersect_key($data, array_flip(['target_months', 'assets']));
        foreach (self::AMOUNTS as $field => $column) {
            if (array_key_exists($field, $data)) {
                $values[$column] = $data[$field] === null ? null : Money::of($data[$field], $currency)->minor;
            }
        }

        DB::transaction(function () use ($userId, $currency, $values, $data) {
            EmergencyFundSetting::updateOrCreate(['user_id' => $userId, 'currency' => $currency->value], $values);
            if (isset($data['account_ids'])) {
                $this->accounts->save($userId, PlanningAccounts::EMERGENCY, $currency->value, array_map(intval(...), array_values($data['account_ids'])));
            }
        });
    }
}
