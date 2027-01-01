<?php

namespace App\Services\Debts;

use Illuminate\Support\Facades\DB;

/** Hangi transfer hangi krediye, kişi borcuna, güne ya da vadeli hesaba ait (ADR 0043, 0094, 0096). */
final class DebtLinks
{
    /**
     * @param  array<int, int|string>  $transferIds
     * @return array<int, array{kind: 'loan'|'debt'|'circle'|'deposit', id: int}> Transfer → sahibi.
     */
    public function for(array $transferIds): array
    {
        if ($transferIds === []) {
            return [];
        }
        $links = [];
        $owners = [
            ['loans', 'id', 'loan', 'transfer_id'], ['loan_payments', 'loan_id', 'loan', 'transfer_id'],
            ['personal_debts', 'id', 'debt', 'transfer_id'], ['personal_debt_payments', 'personal_debt_id', 'debt', 'transfer_id'],
            ['savings_circle_rounds', 'savings_circle_id', 'circle', 'transfer_id'],
            ['term_deposits', 'id', 'deposit', 'open_transfer_id'], ['term_deposits', 'id', 'deposit', 'close_transfer_id'],
        ];
        foreach ($owners as [$table, $column, $kind, $link]) {
            foreach (DB::table($table)->whereIn($link, $transferIds)->pluck($column, $link) as $transfer => $id) {
                $links[(int) $transfer] = ['kind' => $kind, 'id' => (int) $id];
            }
        }

        return $links;
    }
}
