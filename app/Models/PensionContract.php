<?php

namespace App\Models;

use App\Domain\Pension\PensionRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Bireysel emeklilik sözleşmesi (ADR 0102). Tutarları kullanıcı, şirketinin ekranından yazar; hepsi TL'dir.
 *
 * @property int $user_id
 * @property string $company
 * @property CarbonImmutable $started_on Hak ediş ve vergi süresi bu günden sayılır.
 * @property CarbonImmutable|null $retires_on Emekliliğe hak kazanılan gün.
 * @property int|null $monthly_minor Kullanıcının her ay ödediği katkı payı.
 * @property int $paid_minor Bugüne kadar ödenen katkı payı.
 * @property int $savings_minor Katkı paylarının değeri, devlet katkısı hariç.
 * @property int $state_paid_minor Yatan devlet katkısı.
 * @property int $state_value_minor Devlet katkısının değeri.
 * @property CarbonImmutable $valued_on Tutarların okunduğu gün.
 */
class PensionContract extends Model
{
    public const MAX_PER_USER = 50;

    protected $fillable = ['user_id', 'company', 'started_on', 'retires_on', 'monthly_minor', 'paid_minor', 'savings_minor', 'state_paid_minor', 'state_value_minor', 'valued_on'];

    protected $casts = [
        'started_on' => 'immutable_date:Y-m-d',
        'retires_on' => 'immutable_date:Y-m-d',
        'monthly_minor' => 'integer',
        'paid_minor' => 'integer',
        'savings_minor' => 'integer',
        'state_paid_minor' => 'integer',
        'state_value_minor' => 'integer',
        'valued_on' => 'immutable_date:Y-m-d',
    ];

    public function total(): int
    {
        return $this->savings_minor + $this->state_value_minor;
    }

    public function canRetire(CarbonImmutable $day): bool
    {
        return $this->retires_on?->lte($day) ?? false;
    }

    /** @return array{vested: int, tax: int} O gün ayrılanın oranları. */
    public function rates(CarbonImmutable $day): array
    {
        return $this->canRetire($day) ? PensionRules::RETIRED : PensionRules::rates($this->started_on, $day);
    }

    /**
     * @param  array{vested: int, tax: int}  $rates
     * @return array{vested: int, lost: int, tax: int, net: int}
     */
    public function payout(array $rates): array
    {
        return PensionRules::payout($this->paid_minor, $this->savings_minor, $this->state_paid_minor, $this->state_value_minor, $rates);
    }
}
