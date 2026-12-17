<?php

namespace App\Services\NetWorth;

use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyConverter;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\NetWorthItem;
use App\Services\Market\RateHistory;
use App\Services\Portfolio\Asset;
use App\Services\Portfolio\Portfolio;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Net varlık ve geçmişi (ADR 0036): hesaplar, kalan taksitler, elle izlenen
 * kalemler ve altın/döviz portföyü (ADR 0040). Ölçümler ay sonları ve bugündür. Geçmiş saklanmaz; her açılışta
 * hareketlerden çıkar, sonradan düzeltilen kayıt geçmişi de düzeltir.
 */
final class NetWorth
{
    /** Yıl×12+ay cinsinden ölçüm ayları: hareket ayından ölçüm sırasına tek çıkarmayla gidilir. */
    private int $firstMonth;

    private int $last;

    public function __construct(private RateHistory $rates, private Portfolio $portfolio) {}

    /**
     * @return array{dates: list<string>, points: list<array{assets: int, debts: int, net: int, empty: bool}>, changes: array<int, array<string, int>>, missing: list<string>, exact: bool, positions: list<Position>, converter: CurrencyConverter}
     */
    public function for(int $userId, string $currency, int $months, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $dates = [];
        for ($i = $months; $i >= 1; $i--) {
            $dates[] = $today->startOfMonth()->subMonthsNoOverflow($i - 1)->subDay();
        }
        $dates[] = $today;
        $this->last = $months;
        $this->firstMonth = $this->month($today) - $months;

        $accounts = Account::where('user_id', $userId)->orderBy('id')->get();
        $assets = $this->portfolio->for($userId, $dates)['assets'];
        $positions = [...$this->accounts($accounts, $today), ...$this->items($userId, $dates), ...array_map($this->asset(...), $assets)];

        $converters = $this->rates->converters($dates, array_values(array_unique([$currency, ...array_map(fn (Position $p) => $p->currency, $positions)])));
        $timeline = NetWorthTimeline::build($positions, array_column($converters, 'converter'), $currency);

        // Kayıtların başladığı ilk ölçüme kadar olan boş aylar gösterilmez.
        $start = 0;
        while ($start < $this->last && $timeline['points'][$start]['empty']) {
            $start++;
        }

        return [
            'dates' => array_map(fn (CarbonImmutable $d) => $d->toDateString(), array_slice($dates, $start)),
            'points' => array_slice($timeline['points'], $start),
            'changes' => array_slice($timeline['changes'], $start),
            'missing' => $timeline['missing'],
            'exact' => ! in_array(false, [...array_column(array_slice($converters, $start), 'exact'), ...array_column($assets, 'exact')], true),
            'positions' => array_values(array_filter($positions, fn (Position $p) => ($p->current() ?? 0) !== 0 || ($p->source === Position::ITEM && $p->current() !== null))),
            'converter' => end($converters)['converter'],
        ];
    }

    private function month(CarbonImmutable $date): int
    {
        return $date->year * 12 + $date->month;
    }

    /** Ayın ölçüm sırası; ilk ölçümden eski aylar 0'a düşer. */
    private function bucket(int $month): int
    {
        return max(0, min($this->last, $month - $this->firstMonth));
    }

    /**
     * Hesap bakiyeleri ve kalan taksit borçları. Bakiye, aylık toplamlardan
     * birikerek ilerler: hareket sayısı ne olursa olsun hesap × ay satır okunur.
     *
     * @param  Collection<int, Account>  $accounts
     * @return list<Position>
     */
    private function accounts(Collection $accounts, CarbonImmutable $today): array
    {
        $ids = $accounts->modelKeys();
        if ($ids === []) {
            return [];
        }

        $until = $today->toDateString();
        $flows = $this->monthly(DB::table('transactions')->whereIn('account_id', $ids)->where('date', '<=', $until), 'account_id', "CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END");
        $in = $this->monthly(DB::table('transfers')->whereIn('to_account_id', $ids)->where('date', '<=', $until), 'to_account_id', 'amount_minor');
        $out = $this->monthly(DB::table('transfers')->whereIn('from_account_id', $ids)->where('date', '<=', $until), 'from_account_id', '-amount_minor');

        $positions = [];
        $openFrom = [];
        foreach ($accounts as $account) {
            $id = $account->id;
            $moves = [];
            foreach ([$flows[$id] ?? [], $in[$id] ?? [], $out[$id] ?? []] as $rows) {
                foreach ($rows as $month => $minor) {
                    $moves[$month] = ($moves[$month] ?? 0) + $minor;
                }
            }
            // Hesap, açıldığı ya da ilk hareketinin olduğu aydan beri vardır.
            // Açılış zamanı bilinmeyen eski kayıt, dönemin başından beri var sayılır.
            $created = $account->created_at === null ? $this->firstMonth : $this->month(BusinessDate::dateOf($account->created_at->toImmutable()));
            $first = $this->bucket(min([$created, ...array_keys($moves)]));
            $closed = $account->archived_at === null ? PHP_INT_MAX : $this->bucket($this->month(BusinessDate::dateOf($account->archived_at->toImmutable())));
            $openFrom[$id] = [$first, $closed];

            $perPoint = fn (array $rows): array => array_reduce(array_keys($rows), function (array $sum, int $month) use ($rows) {
                $k = $this->bucket($month);
                $sum[$k] = ($sum[$k] ?? 0) + $rows[$month];

                return $sum;
            }, []);
            $moved = $perPoint($moves);
            $balance = $account->opening_balance->minor;
            $balances = [];
            for ($k = 0; $k <= $this->last; $k++) {
                $balance += $moved[$k] ?? 0;
                $balances[] = $k >= $first && $k < $closed ? $balance : null;
            }
            $positions[] = new Position(Position::ACCOUNT, $account->currency, $balances, $perPoint($flows[$id] ?? []), $account->name, $account->type, $id);
        }

        return [...$positions, ...$this->installments($accounts, $openFrom, $today)];
    }

    /**
     * Kalan taksitler: bugünkü kalan borca, o günden sonra yazılmış taksitler
     * geri eklenerek geçmişe yürünür. Erken kapama böylece kendi gününde
     * görünür; iptal edilen planın yazılmamış taksitleri geçmişten de çıkar.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, array{0: int, 1: int}>  $openFrom
     * @return list<Position>
     */
    private function installments(Collection $accounts, array $openFrom, CarbonImmutable $today): array
    {
        $plans = InstallmentPlan::whereIn('account_id', $accounts->modelKeys())->orderBy('id')->get();
        if ($plans->isEmpty()) {
            return [];
        }
        $posted = $this->monthly(
            DB::table('transactions')->whereIn('installment_plan_id', $plans->modelKeys())->where('date', '<=', $today->toDateString()),
            'installment_plan_id', 'amount_minor',
        );

        $positions = [];
        foreach ($plans as $plan) {
            [$first, $closed] = $openFrom[$plan->account_id];
            $first = max($first, $this->bucket($this->month($plan->purchase_date)));
            $later = [];
            foreach ($posted[$plan->id] ?? [] as $month => $minor) {
                $k = $this->bucket($month);
                $later[$k] = ($later[$k] ?? 0) + $minor;
            }
            $remaining = $plan->remaining()->minor;
            $balances = [];
            for ($k = $this->last; $k >= 0; $k--) {
                $balances[$k] = $k >= $first && $k < $closed ? -$remaining : null;
                $remaining += $later[$k] ?? 0;
            }
            ksort($balances);
            $positions[] = new Position(Position::INSTALLMENTS, $plan->currency, array_values($balances), [], (string) $plan->description, 'installments', $plan->id);
        }

        return $positions;
    }

    /**
     * Elle izlenen kalemler: değerler tarih sırasıyla, ölçüm günleriyle yan yana
     * tek geçişte okunur (model kurulmaz). NetWorthItem::valueOn ile aynı sonuç.
     *
     * @param  list<CarbonImmutable>  $dates
     * @return list<Position>
     */
    private function items(int $userId, array $dates): array
    {
        $items = NetWorthItem::where('user_id', $userId)->orderBy('id')->get();
        $values = [];
        $rows = DB::table('net_worth_values')->whereIn('net_worth_item_id', $items->modelKeys())
            ->orderBy('net_worth_item_id')->orderBy('valued_on')->get(['net_worth_item_id', 'valued_on', 'amount_minor']);
        foreach ($rows as $row) {
            $values[(int) $row->net_worth_item_id][] = [substr((string) $row->valued_on, 0, 10), (int) $row->amount_minor];
        }
        $days = array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates);

        $positions = [];
        foreach ($items as $item) {
            $own = $values[$item->id] ?? [];
            $closed = $item->closed_on?->toDateString();
            $sign = $item->kind->isDebt() ? -1 : 1;
            $balances = [];
            $n = 0;
            foreach ($days as $day) {
                while (isset($own[$n]) && $own[$n][0] <= $day) {
                    $n++;
                }
                $balances[] = $n === 0 || ($closed !== null && $closed <= $day) ? null : $sign * $own[$n - 1][1];
            }
            $positions[] = new Position(
                Position::ITEM, $item->currency, $balances, [], $item->name, $item->kind->value, $item->id,
                $own === [] ? null : $own[array_key_last($own)][0],
            );
        }

        return $positions;
    }

    /** Portföydeki varlık: değeri, ve iki ölçüm arasında ona konan net para. */
    private function asset(Asset $asset): Position
    {
        $flows = [];
        $before = 0;
        foreach ($asset->costs as $k => $cost) {
            $invested = $cost - $asset->realised[$k];
            $flows[$k] = $invested - $before;
            $before = $invested;
        }

        return new Position(
            Position::PORTFOLIO, Currency::TRY->value,
            array_map(fn (int $quantity, int $value) => $quantity === 0 ? null : $value, $asset->quantities, $asset->values),
            $flows, $asset->symbol, 'portfolio',
        );
    }

    /**
     * Aylık toplamlar.
     *
     * @param  Builder  $query
     * @param  'account_id'|'to_account_id'|'from_account_id'|'installment_plan_id'  $key
     * @param  literal-string  $amount
     * @return array<int, array<int, int>> Kayıt → ay (yıl×12+ay) → kuruş.
     */
    private function monthly($query, string $key, string $amount): array
    {
        $result = [];
        $rows = $query->groupBy($key, 'ym')
            ->selectRaw("{$key} AS id, EXTRACT(YEAR_MONTH FROM date) AS ym, SUM({$amount}) AS minor")->get();
        foreach ($rows as $row) {
            $result[(int) $row->id][intdiv((int) $row->ym, 100) * 12 + (int) $row->ym % 100] = (int) $row->minor;
        }

        return $result;
    }
}
