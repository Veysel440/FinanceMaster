<?php

namespace App\Http\Requests\Rule;

class UpdateTransactionRuleRequest extends StoreTransactionRuleRequest
{
    protected function presence(): string
    {
        return 'sometimes';
    }
}
