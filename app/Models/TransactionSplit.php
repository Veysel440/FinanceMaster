<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İşlemin ana kategoriden başka kategoriye ayrılan payı (ADR 0038). Para birimi
 * işleminkidir. Yalnızca SyncTransactionSplits yazar.
 *
 * @property int $transaction_id
 * @property int $category_id
 * @property int $amount_minor
 */
class TransactionSplit extends Model
{
    public $timestamps = false;

    protected $fillable = [];

    protected $casts = ['transaction_id' => 'integer', 'category_id' => 'integer', 'amount_minor' => 'integer'];

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
