<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kaydedilmiş bir SMS'in izi (ADR 0021). SMS metni saklanmaz; `digest`
 * kullanıcıya özel anahtarla alınmış HMAC'tir, metne geri çevrilemez ve
 * kısa SMS'lerde bile tahminle bulunamaz. Bağlı işlem ya da plan silinince
 * iz de silinir.
 */
class SmsReceipt extends Model
{
    public const UPDATED_AT = null;

    /** Hepsi kodda verilir; istekten alınmaz. */
    protected $fillable = ['user_id', 'digest', 'transaction_id', 'installment_plan_id'];
}
