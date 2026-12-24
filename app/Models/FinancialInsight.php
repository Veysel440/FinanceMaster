<?php

namespace App\Models;

use App\Domain\Insight\InsightType;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Kullanıcının bir içgörüsü (ADR 0062). Yalnızca FinancialInsights yazar.
 *
 * @property InsightType $type
 * @property string $subject Kategori, kural, bütçe ya da hedef kimliği; genel içgörüde boş.
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $dismissed_at
 * @property CarbonImmutable|null $snoozed_until
 * @property CarbonImmutable|null $resolved_at Koşul artık yok ya da dönemi geçti.
 * @property CarbonImmutable|null $created_at
 */
class FinancialInsight extends Model
{
    public const STATUSES = ['open', 'snoozed', 'dismissed'];

    protected $fillable = [];

    protected $casts = [
        'type' => InsightType::class,
        'data' => 'array',
        'amount_minor' => 'integer',
        'priority' => 'integer',
        'read_at' => 'immutable_datetime',
        'dismissed_at' => 'immutable_datetime',
        'snoozed_until' => 'immutable_date',
        'resolved_at' => 'immutable_datetime',
        'created_at' => 'immutable_datetime',
    ];

    /**
     * Koşulu süren içgörüler, önce en önemlisi.
     *
     * @param  Builder<FinancialInsight>  $query
     */
    public function scopeWithStatus(Builder $query, string $status): void
    {
        $today = BusinessDate::todayString();
        $query->whereNull('resolved_at')->orderByDesc('priority')->orderBy('id');
        match ($status) {
            'dismissed' => $query->whereNotNull('dismissed_at'),
            'snoozed' => $query->whereNull('dismissed_at')->where('snoozed_until', '>', $today),
            default => $query->whereNull('dismissed_at')->where(fn (Builder $q) => $q->whereNull('snoozed_until')->orWhere('snoozed_until', '<=', $today)),
        };
    }

    /** @return 'new'|'read'|'snoozed'|'dismissed'|'resolved' */
    public function status(): string
    {
        return match (true) {
            $this->resolved_at !== null => 'resolved',
            $this->dismissed_at !== null => 'dismissed',
            $this->snoozed_until !== null && $this->snoozed_until->toDateString() > BusinessDate::todayString() => 'snoozed',
            $this->read_at !== null => 'read',
            default => 'new',
        };
    }
}
