<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetAlert extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['budget_id', 'threshold'];

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }
}
