<?php

namespace App\Http\Requests\Concerns;

use App\Models\Account;
use Illuminate\Validation\Rule;

/** Plana girecek hesaplar: kullanıcının kendi, açık, aynı birimdeki ve kart olmayan hesapları. */
trait PlanningAccountRules
{
    /** @return list<mixed> */
    protected function planningAccount(): array
    {
        $currency = $this->input('currency');

        return ['integer', 'distinct', Rule::exists('accounts', 'id')
            ->where('user_id', $this->user()->id)
            ->where('currency', is_string($currency) ? $currency : '')
            ->whereNot('type', Account::CREDIT_CARD)
            ->whereNull('archived_at')];
    }
}
