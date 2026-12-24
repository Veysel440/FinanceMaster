<?php

namespace App\Models;

use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kategorilere dağılan gider ve iadeleri tek amaç altında toplar (ADR 0066).
 * İşlem kategorisinde kalır; proje bütçe ve raporları değiştirmez.
 *
 * @property 'limited'|'ongoing' $kind
 * @property CarbonImmutable|null $starts_on
 * @property int|null $budget_minor Süreli projede toplam, süren projede aylık bütçe (ADR 0068).
 * @property CarbonImmutable|null $ends_on Geçtiyse proje bitmiştir; geç gelen gider yine bağlanabilir.
 */
class Project extends Model
{
    /** Başı ve sonu olan: tatil, düğün, tadilat. */
    public const LIMITED = 'limited';

    /** Süren: araba, ev, evcil hayvan. */
    public const ONGOING = 'ongoing';

    public const KINDS = [self::LIMITED, self::ONGOING];

    public const MAX_PER_USER = 100;

    protected $fillable = ['user_id', 'name', 'kind', 'starts_on', 'ends_on', 'budget_minor', 'budget_currency'];

    protected $casts = ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'budget_minor' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOngoing(): bool
    {
        return $this->kind === self::ONGOING;
    }

    public function isFinished(): bool
    {
        return $this->ends_on !== null && $this->ends_on->toDateString() < BusinessDate::todayString();
    }

    /**
     * Kuralın bağlayacağı proje: yalnızca projenin günlerine düşen kayıt bağlanır (ADR 0067).
     * Biten tatilin kuralı sonraki harcamaları tatile yazmaz; geç gelen gideri kullanıcı bağlar.
     */
    public static function idFor(?self $project, string $date): ?int
    {
        return $project === null
            || ($project->starts_on !== null && $date < $project->starts_on->toDateString())
            || ($project->ends_on !== null && $date > $project->ends_on->toDateString()) ? null : $project->id;
    }

    /** @return Collection<int, Project> Sürenler önce, sonra bitenler; ada göre. */
    public static function listOf(int $userId): Collection
    {
        return self::where('user_id', $userId)->orderBy('name')->orderBy('id')->get()
            ->sortBy(fn (self $p) => $p->isFinished())->values();
    }
}
