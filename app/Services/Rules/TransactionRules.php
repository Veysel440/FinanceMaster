<?php

namespace App\Services\Rules;

use App\Models\TransactionRule;

class TransactionRules
{
    /** Etkin kurallar: önce küçük öncelik, eşitlikte önce eklenen. */
    public function forUser(int $userId): RuleSet
    {
        return new RuleSet(
            TransactionRule::with('project')->where('user_id', $userId)
                ->where('is_active', true)
                ->orderBy('priority')->orderBy('id')
                ->get()->all(),
        );
    }
}
