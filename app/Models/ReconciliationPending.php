<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mutabakatta "bankada yok" işaretlenen hareket; ikisinden biri doludur.
 *
 * @property int|null $transaction_id
 * @property int|null $transfer_id
 */
class ReconciliationPending extends Model
{
    protected $table = 'reconciliation_pending';

    public $timestamps = false;

    protected $fillable = [];
}
