<?php

namespace App\Services\Planning;

use App\Actions\Recurring\SaveRecurringRule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\RecurringRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Elle girilmiş kayıtlardan bulunan düzenli ödeme önerileri: listeleme,
 * kurala çevirme ve gizleme. API ve web aynı yolu kullanır. Öneri her
 * seferinde sunucuda yeniden hesaplanır; istemciden yalnızca seri anahtarı
 * gelir, tutar ve hesap kayıtlardan okunur (ADR 0027).
 */
class RecurringSuggestions
{
    public function __construct(
        private RecurringDetector $detector,
        private SaveRecurringRule $save,
    ) {}

    /**
     * Gizlenmemiş öneriler.
     *
     * @return list<array<string, mixed>>
     */
    public function open(int $userId): array
    {
        $found = [...$this->detector->detect($userId), ...$this->detector->yearly($userId)];
        if ($found === []) {
            return [];
        }
        $hidden = DB::table('recurring_suggestion_notices')->where('user_id', $userId)
            ->whereIn('series_key', array_column($found, 'key'))
            ->whereNotNull('dismissed_at')
            ->pluck('series_key')->flip();

        return array_values(array_filter($found, fn (array $s) => ! $hidden->has($s['key'])));
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, string $key): ?array
    {
        foreach ($this->open($userId) as $s) {
            if (hash_equals($s['key'], $key)) {
                return $s;
            }
        }

        return null;
    }

    /**
     * Öneriyi kurala çevirir; ilk tekrar bir sonraki beklenen gündür. Kullanıcı
     * satırı kilitlenir ve öneri kilit altında yeniden hesaplanır: eşzamanlı iki
     * tık aynı seriden iki kural açamaz (ikincisi seriyi kapsanmış bulur).
     */
    public function accept(int $userId, string $key): ?RecurringRule
    {
        return DB::transaction(function () use ($userId, $key) {
            User::whereKey($userId)->lockForUpdate()->first();
            $s = $this->find($userId, $key);

            return $s === null ? null : $this->save->create($userId, [
                'account_id' => $s['account_id'],
                'category_id' => $s['category_id'],
                'type' => $s['type'],
                'amount' => Money::ofMinor($s['amount_minor'], Currency::from($s['currency']))->toDecimal(),
                'amount_varies' => $s['amount_varies'],
                'description' => Str::limit($s['description'], 255, ''),
                'frequency' => $s['frequency'],
                'interval' => 1,
                'start_date' => $s['next_date'],
            ]);
        });
    }

    /** Öneriyi gizler; seri bir daha önerilmez ve bildirilmez. Geçersiz anahtar false. */
    public function dismiss(int $userId, string $key): bool
    {
        if ($this->find($userId, $key) === null) {
            return false;
        }
        DB::table('recurring_suggestion_notices')->upsert(
            [['user_id' => $userId, 'series_key' => $key, 'dismissed_at' => now(), 'created_at' => now()]],
            ['user_id', 'series_key'],
            ['dismissed_at'],
        );

        return true;
    }
}
