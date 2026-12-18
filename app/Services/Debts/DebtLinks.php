<?php

namespace App\Services\Debts;

use Illuminate\Support\Facades\DB;

/** Hangi transfer hangi borca ya da krediye ait (ADR 0043). */
final class DebtLinks
{
    /**
     * @param  array<int, int|string>  $transferIds
     * @return array<int, array{loan: bool, id: int}> Transfer → kredi ya da kişi borcu.
     */
    public function for(array $transferIds): array
    {
        if ($transferIds === []) {
            return [];
        }
        $links = [];
        foreach ([['loans', 'id', true], ['loan_payments', 'loan_id', true], ['personal_debts', 'id', false], ['personal_debt_payments', 'personal_debt_id', false]] as [$table, $column, $loan]) {
            foreach (DB::table($table)->whereIn('transfer_id', $transferIds)->pluck($column, 'transfer_id') as $transfer => $id) {
                $links[(int) $transfer] = ['loan' => $loan, 'id' => (int) $id];
            }
        }

        return $links;
    }
}
