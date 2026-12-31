<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kiraya verilen evin gerçek gideri (ADR 0092; Gelir Vergisi Kanunu m. 74).
 *
 * @property int $user_id
 * @property int $rental_home_id
 * @property int|null $transaction_id Giderin yazıldığı işlem; tutar ondan küçük olabilir.
 * @property string $kind
 * @property CarbonImmutable $spent_on Hangi yılın gideri olduğunu belirler.
 * @property int $amount_minor Kullanıcının kendi payı, kuruş.
 * @property string|null $note
 */
class RentalHomeExpense extends Model
{
    /** Konut alış bedelinin %5'i: yalnızca o evin kirasından ve tek ev için indirilir. */
    public const PRICE_SHARE = 'price_share';

    /** Konutta indirilemeyen kredi faizi bilerek yoktur (7566 sayılı Kanun, 1.1.2025). */
    public const KINDS = ['repair', 'insurance', 'utilities', 'management', 'tax', 'depreciation', self::PRICE_SHARE, 'own_rent', 'compensation'];

    public const MAX_PER_USER = 2000;

    protected $fillable = ['user_id', 'rental_home_id', 'transaction_id', 'kind', 'spent_on', 'amount_minor', 'note'];

    protected $casts = ['rental_home_id' => 'integer', 'transaction_id' => 'integer', 'spent_on' => 'immutable_date:Y-m-d', 'amount_minor' => 'integer'];

    /** @return BelongsTo<RentalHome, $this> */
    public function home(): BelongsTo
    {
        return $this->belongsTo(RentalHome::class, 'rental_home_id');
    }
}
