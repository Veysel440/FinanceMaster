<?php

namespace App\Services\Debts;

use Illuminate\Support\Facades\DB;

/** Hangi transfer hangi krediye, kişi borcuna ya da güne ait (ADR 0043, 0094). */
final class DebtLinks
{
    /**
     * @param  array<int, int|string>  $transferIds
     * @return array<int, array{kind: 'loan'|'debt'|'circle', id: int}> Transfer → sahibi.
     */
    public function for(array $transferIds): array
    {
        if ($transferIds === []) {
            return [];
        }
        $links = [];
        foreach ([['loans', 'id', 'loan'], ['loan_payments', 'loan_id', 'loan'], ['personal_debts', 'id', 'debt'], ['personal_debt_payments', 'personal_debt_id', 'debt'], ['savings_circle_rounds', 'savings_circle_id', 'circle']] as [$table, $column, $kind]) {
            foreach (DB::table($table)->whereIn('transfer_id', $transferIds)->pluck($column, 'transfer_id') as $transfer => $id) {
                $links[(int) $transfer] = ['kind' => $kind, 'id' => (int) $id];
            }
        }

        return $links;
    }
}
