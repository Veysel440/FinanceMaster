<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Takip edilen hisse (ADR 0097). Adet, fiyat ve tutar tutmaz (ADR 0081).
 *
 * @property int $user_id
 * @property int $stock_id
 * @property string|null $note
 * @property-read Stock $stock
 */
class StockWatch extends Model
{
    /** Kullanıcı başına en fazla hisse. */
    public const MAX_PER_USER = 100;

    protected $fillable = ['user_id', 'stock_id', 'note'];

    /** Takibe alır ya da eldeki kaydı verir; sınır doluysa null. Kod listede yoksa 404. */
    public static function follow(int $userId, string $code): ?self
    {
        $stock = Stock::where('live_code', $code)->first() ?? abort(404);
        $watch = self::where('user_id', $userId)->where('stock_id', $stock->id)->first();

        return match (true) {
            $watch !== null => $watch,
            self::where('user_id', $userId)->count() >= self::MAX_PER_USER => null,
            default => self::createOrFirst(['user_id' => $userId, 'stock_id' => $stock->id]),
        };
    }

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
