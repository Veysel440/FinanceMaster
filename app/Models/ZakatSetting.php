<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kullanıcının zekât yılı ve hesaba kattığı kalemler (ADR 0102).
 *
 * @property int $user_id
 * @property CarbonImmutable|null $started_on Zekât yılının başladığı gün.
 * @property array<string, bool> $choices Kalem → hesaba katılsın mı; yalnızca varsayılandan farklı olanlar.
 */
class ZakatSetting extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'started_on', 'choices'];

    protected $attributes = ['choices' => '[]'];

    protected $casts = ['started_on' => 'immutable_date:Y-m-d', 'choices' => 'array'];
}
