<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "Ya olursa" senaryosu (ADR 0035). Gerçek kayıtlara dokunmaz; yalnızca
 * değişiklik listesini tutar, sonuç her açılışta hesaplanır.
 *
 * @property string $currency ISO 4217 kodu.
 */
class Scenario extends Model
{
    public const MAX_PER_USER = 20;

    public const MAX_CHANGES = 30;

    protected $fillable = ['user_id', 'name', 'currency'];

    /**
     * Mevcut planla karşılaştırma (Scenarios::compare). Veritabanına yazılmaz.
     *
     * @var array{has_account: bool, forecast: array<string, mixed>, plan: array<string, mixed>, result: array<string, mixed>}|null
     */
    public ?array $comparison = null;

    /**
     * Hedeflere ve acil durum fonuna etkisi (ScenarioImpact). Veritabanına yazılmaz.
     *
     * @var array<string, mixed>|null
     */
    public ?array $impact = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Adı "changes" değil: Eloquent'in kendi $changes özelliğiyle karışırdı.
     *
     * @return HasMany<ScenarioChange, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(ScenarioChange::class)->orderBy('starts_on')->orderBy('id');
    }
}
