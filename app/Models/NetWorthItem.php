<?php

namespace App\Models;

use App\Services\NetWorth\ItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Elle izlenen varlık ya da borç (ADR 0036). Değeri tarihli kayıtlardadır;
 * bir günün değeri, o güne kadar yazılmış son değerdir.
 *
 * @property ItemKind $kind
 * @property CarbonImmutable|null $closed_on Satıldığı ya da bittiği gün; o günden sonra sıfırdır.
 * @property-read Collection<int, NetWorthValue> $values Eskiden yeniye.
 * @property-read NetWorthValue|null $latestValue
 */
class NetWorthItem extends Model
{
    public const MAX_PER_USER = 50;

    public const MAX_VALUES = 240;

    protected $fillable = ['user_id', 'name', 'kind', 'currency', 'closed_on'];

    protected $casts = ['kind' => ItemKind::class, 'closed_on' => 'immutable_date'];

    /** @return HasMany<NetWorthValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(NetWorthValue::class)->orderBy('valued_on');
    }

    /**
     * Son değer; ileri tarihli değer yazılamadığı için bugünküdür.
     *
     * @return HasOne<NetWorthValue, $this>
     */
    public function latestValue(): HasOne
    {
        return $this->hasOne(NetWorthValue::class)->ofMany('valued_on');
    }

    /** İşaretli değer (borç eksi); o gün yoksa ya da kapandıysa null. Değerler yüklenmiş olmalıdır. */
    public function valueOn(CarbonImmutable $day): ?int
    {
        if ($this->closed_on !== null && $this->closed_on->lessThanOrEqualTo($day)) {
            return null;
        }
        $value = null;
        foreach ($this->values as $row) {
            if ($row->valued_on->greaterThan($day)) {
                break;
            }
            $value = $row->amount_minor;
        }

        return $value === null ? null : ($this->kind->isDebt() ? -$value : $value);
    }
}
