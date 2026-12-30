<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * İzlenen borçtan çıkış planı (ADR 0084).
 *
 * @property int $user_id
 * @property int $monthly_minor
 * @property 'rate'|'small' $sort Artan paranın gittiği sıra.
 * @property array<int, int> $rates Kullanıcının yazdığı aylık oranlar: kart → on binde bir.
 * @property list<int> $card_ids Plana giren kartlar.
 * @property CarbonImmutable $start_month İlk ödemenin ayı.
 * @property list<int> $balances Plana göre her ay sonunda kalan borç, bekleyen taksitler dahil.
 */
class SavedCardPayoff extends Model
{
    protected $table = 'card_payoff_plans';

    protected $fillable = ['user_id', 'monthly_minor', 'sort', 'rates', 'card_ids', 'start_month', 'balances'];

    protected $casts = [
        'monthly_minor' => 'integer',
        'rates' => 'array',
        'card_ids' => 'array',
        'start_month' => 'immutable_date',
        'balances' => 'array',
    ];
}
