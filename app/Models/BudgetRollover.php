<?php

namespace App\Models;

use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kategorinin devir kuralı (ADR 0041). Devreden tutar saklanmaz. Yalnızca
 * ChangeBudgetRollover yazar; toplu atamaya kapalıdır.
 *
 * @property int $user_id
 * @property int $category_id
 * @property string $currency Kural yalnızca bu para birimindeki bütçelere uygulanır.
 * @property RolloverMode $mode
 * @property int|null $cap_minor
 * @property Carbon $starts_month
 */
class BudgetRollover extends Model
{
    protected $fillable = [];

    protected $casts = [
        'user_id' => 'integer',
        'category_id' => 'integer',
        'mode' => RolloverMode::class,
        'cap_minor' => 'integer',
        'starts_month' => 'date:Y-m-d',
    ];

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function rule(): RolloverRule
    {
        return new RolloverRule($this->mode, $this->starts_month->format('Y-m'), $this->cap_minor);
    }
}
