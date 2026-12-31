<?php

namespace App\Models;

use App\Services\Planning\Deadlines;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Son günleri izlenen araç (ADR 0089). Son günler o gün dâhildir; gideri burada tutulmaz, bağlı projeden okunur.
 *
 * @property int $user_id
 * @property int|null $project_id Aracın giderlerini toplayan süren proje.
 * @property string $name
 * @property bool $mtv Bu araç için motorlu taşıtlar vergisi ödeniyor.
 * @property int|null $mtv_minor Bir MTV taksiti, kuruş; kullanıcı yazar, uygulama hesaplamaz.
 * @property CarbonImmutable|null $mtv_paid_due Ödendi işaretlenen son MTV taksitinin son günü.
 * @property CarbonImmutable|null $inspection_on
 * @property CarbonImmutable|null $exhaust_on
 * @property CarbonImmutable|null $insurance_on
 * @property CarbonImmutable|null $casco_on
 * @property CarbonImmutable|null $closed_on Artık izlenmiyor (satıldı).
 */
class Vehicle extends Model
{
    /** Kullanıcı başına en fazla araç; sayfa her aracın maliyetini ayrı okur. */
    public const MAX_PER_USER = 10;

    /** Kullanıcının yazdığı son günler: alan => takvim ve hatırlatma türü. */
    public const DATES = [
        'inspection_on' => Deadlines::INSPECTION,
        'exhaust_on' => Deadlines::EXHAUST,
        'insurance_on' => Deadlines::INSURANCE,
        'casco_on' => Deadlines::CASCO,
    ];

    protected $fillable = ['user_id', 'project_id', 'name', 'mtv', 'mtv_minor', 'mtv_paid_due', 'inspection_on', 'exhaust_on', 'insurance_on', 'casco_on', 'closed_on'];

    protected $casts = [
        'mtv' => 'boolean',
        'mtv_minor' => 'integer',
        'mtv_paid_due' => 'immutable_date:Y-m-d',
        'inspection_on' => 'immutable_date:Y-m-d',
        'exhaust_on' => 'immutable_date:Y-m-d',
        'insurance_on' => 'immutable_date:Y-m-d',
        'casco_on' => 'immutable_date:Y-m-d',
        'closed_on' => 'immutable_date:Y-m-d',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * İzlenenler son günü en yakın (ya da geçmiş) olandan, izlenmeyenler son bırakılandan başlar.
     *
     * @return array{open: Collection<int, self>, closed: Collection<int, self>}
     */
    public static function listOf(int $userId, CarbonImmutable $today): array
    {
        [$open, $closed] = self::with('project')->where('user_id', $userId)->orderBy('name')->orderBy('id')->get()
            ->partition(fn (self $v) => $v->closed_on === null);

        return [
            'open' => $open->sortBy(fn (self $v) => collect([$v->nextMtv($today), ...array_map(fn (string $field) => $v->{$field}, array_keys(self::DATES))])
                ->filter()->map->toDateString()->min() ?? '9999')->values(),
            'closed' => $closed->sortByDesc('closed_on')->values(),
        ];
    }

    /**
     * MTV taksitlerinin son günleri, iki uç dâhil: ocak ve temmuzun son günü (197 sayılı Kanun m. 9).
     * Hafta sonuna rastlayan gün pazartesiye geçer (Vergi Usul Kanunu m. 18).
     * shortcut: bayrama rastlayan ya da idarenin uzattığı süre bilinmez; gösterilen gün yasal günden önce olabilir, sonra olamaz.
     *
     * @return list<CarbonImmutable>
     */
    public static function mtvDues(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dues = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach ([1, 7] as $month) {
                $due = CarbonImmutable::parse(sprintf('%d-%02d-31', $year, $month));
                $due = $due->isWeekend() ? $due->next(CarbonImmutable::MONDAY) : $due;
                if ($due->betweenIncluded($from, $to)) {
                    $dues[] = $due;
                }
            }
        }

        return $dues;
    }

    /** Günü gelen ilk taksit; ödendi işaretlenmiş olabilir. */
    public static function currentMtv(CarbonImmutable $today): CarbonImmutable
    {
        return self::mtvDues($today, $today->addYear())[0];
    }

    public function isMtvPaid(CarbonImmutable $due): bool
    {
        return $this->mtv_paid_due !== null && $due->lessThanOrEqualTo($this->mtv_paid_due);
    }

    /** Ödenmemiş ilk taksitin son günü; MTV ödenmiyorsa null. */
    public function nextMtv(CarbonImmutable $today): ?CarbonImmutable
    {
        return $this->mtv ? collect(self::mtvDues($today, $today->addYear()))->first(fn (CarbonImmutable $due) => ! $this->isMtvPaid($due)) : null;
    }
}
