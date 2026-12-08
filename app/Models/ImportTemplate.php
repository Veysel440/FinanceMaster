<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Öğrenilmiş ekstre şablonu (ADR 0020). Kullanıcı bir dosyayı içe
 * aktardığında kullandığı sütun eşlemesi başlık parmak iziyle saklanır;
 * aynı bankanın sonraki dosyası bu eşlemeyle açılır.
 *
 * @property list<string> $headers
 * @property array<string, mixed> $mapping Alan → {name, index} ya da null (JSON; okurken denetlenir).
 * @property bool|null $learned_on_card Öğrenildiği hesap kart mıydı; eski şablonlarda bilinmez (null).
 */
class ImportTemplate extends Model
{
    /** Kullanıcı başına en fazla şablon; dolunca en uzun süredir kullanılmayan çıkar. */
    public const MAX_PER_USER = 50;

    /** Sahip, parmak izi ve sayaçlar kodda forceFill ile yazılır. */
    protected $fillable = ['name', 'headers', 'mapping', 'invert'];

    protected $casts = [
        'headers' => 'array',
        'mapping' => 'array',
        'invert' => 'boolean',
        'learned_on_card' => 'boolean',
        'uses' => 'integer',
        'last_used_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
