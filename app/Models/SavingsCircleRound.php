<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Günün bir dönemi (ADR 0093).
 *
 * @property int $savings_circle_id
 * @property int $number
 * @property CarbonImmutable $due_on
 * @property bool $mine Toplananı kullanıcı alıyor.
 * @property string|null $person Toplananı alan kişi; kullanıcı isterse yazar.
 * @property CarbonImmutable|null $done_on Verildi ya da alındı.
 * @property int|null $quantity İşaretlendiğinde verilen ya da alınan miktar; gün sonradan değişse de aynı kalır.
 */
class SavingsCircleRound extends Model
{
    protected $fillable = ['savings_circle_id', 'number', 'due_on', 'mine', 'person', 'done_on', 'quantity'];

    protected $casts = [
        'number' => 'integer', 'mine' => 'boolean', 'quantity' => 'integer',
        'due_on' => 'immutable_date:Y-m-d', 'done_on' => 'immutable_date:Y-m-d',
    ];
}
