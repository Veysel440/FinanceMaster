<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Support\SharedReads;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Harcama planı ve acil durum fonuna giren hesaplar; seçim yoksa hesap türüne göre varsayılan. */
final class PlanningAccounts
{
    public const SPENDING = 'spending';

    public const EMERGENCY = 'emergency';

    /** Seçim yapılmamışken sayılan türler. Kredi kartı hiçbir zaman para değildir. */
    private const DEFAULT_TYPES = [self::SPENDING => ['bank', 'cash'], self::EMERGENCY => ['savings']];

    /** @return list<string> Hesabı olan birimler; ana birim önce ve her zaman. */
    public function currencies(int $userId, ?string $main): array
    {
        $used = Account::where('user_id', $userId)->active()->where('type', '!=', Account::CREDIT_CARD)->distinct()->orderBy('currency')->pluck('currency')->all();

        return array_values(array_unique([$main ?: 'TRY', ...$used]));
    }

    /** @return Collection<int, Account> Seçilebilecek hesaplar. */
    public function candidates(int $userId, string $currency): Collection
    {
        return Account::activeOf($userId)->where('currency', $currency)->where('type', '!=', Account::CREDIT_CARD)->values();
    }

    /**
     * @param  Collection<int, Account>  $candidates
     * @return list<int>
     */
    public function selected(int $userId, string $purpose, Collection $candidates): array
    {
        $chosen = SharedReads::get('planning_accounts:'.$userId, fn () => DB::table('planning_accounts')->where('user_id', $userId)->get(['purpose', 'account_id']))->where('purpose', $purpose)->pluck('account_id')->all();
        $selected = $candidates->whereIn('id', $chosen);

        // Seçilen hesapların hepsi arşivlendiyse ya da silindiyse varsayılana dönülür.
        return array_values(($selected->isNotEmpty() ? $selected : $candidates->whereIn('type', self::DEFAULT_TYPES[$purpose]))->modelKeys());
    }

    /** @param  list<int>  $accountIds  Doğrulanmış; boşsa varsayılana dönülür. */
    public function save(int $userId, string $purpose, string $currency, array $accountIds): void
    {
        DB::transaction(function () use ($userId, $purpose, $currency, $accountIds) {
            DB::table('planning_accounts')->where('user_id', $userId)->where('purpose', $purpose)
                ->whereIn('account_id', Account::where('user_id', $userId)->where('currency', $currency)->select('id'))->delete();
            DB::table('planning_accounts')->insertOrIgnore(array_map(fn (int $id) => ['user_id' => $userId, 'purpose' => $purpose, 'account_id' => $id], $accountIds));
        });
    }
}
