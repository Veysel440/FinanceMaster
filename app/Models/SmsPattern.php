<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Öğrenilmiş SMS kalıbı (ADR 0021). Kullanıcı bir SMS'i onaylayıp kaydettiğinde
 * kalıbın HMAC izi ve hangi belirtecin ne olduğu (işyeri grubu, tutar sırası,
 * tür) saklanır; aynı bankanın sonraki SMS'i tahminsiz okunur. SMS metni ya
 * da kalıbın düz yazısı saklanmaz.
 *
 * @property array{merchant: int|null, amount: int|null, type: 'income'|'expense'|null} $roles
 */
class SmsPattern extends Model
{
    /** Kullanıcı başına en fazla kalıp; dolunca en uzun süredir kullanılmayan çıkar. */
    public const MAX_PER_USER = 50;

    /** Sahip, iz ve sayaçlar kodda forceFill ile yazılır. */
    protected $fillable = ['class', 'roles'];

    protected $casts = [
        'roles' => 'array',
        'uses' => 'integer',
        'last_used_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
