<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kullanıcının bir ev ve yıl için kendi yazdığı kira toplamı; kayıtların yerine geçer (ADR 0091).
 *
 * @property int $rental_home_id
 * @property int $year
 * @property int $amount_minor Evin toplamı, paydan önce; kuruş.
 */
class RentalHomeTotal extends Model
{
    protected $fillable = ['rental_home_id', 'year', 'amount_minor'];

    protected $casts = ['year' => 'integer', 'amount_minor' => 'integer'];
}
