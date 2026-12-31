<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * İstisna hakkını belirleyen, uygulamanın bilemeyeceği yanıtlar; yıl başına bir (ADR 0091).
 *
 * @property int $user_id
 * @property int $year
 * @property bool $business Ticari, zirai ya da mesleki kazancı var.
 * @property bool $over_limit Bütün brüt gelirleri yılın sınırını aşıyor.
 * @property bool $other_income Beyan edilecek başka geliri var.
 */
class RentTaxAnswer extends Model
{
    public const QUESTIONS = ['business', 'over_limit', 'other_income'];

    protected $fillable = ['user_id', 'year', ...self::QUESTIONS];

    protected $casts = ['year' => 'integer', 'business' => 'boolean', 'over_limit' => 'boolean', 'other_income' => 'boolean'];
}
