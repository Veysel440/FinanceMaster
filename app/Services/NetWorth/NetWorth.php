<?php

namespace App\Services\NetWorth;

use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyConverter;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Services\Market\MarketRates;
use App\Services\Market\RateHistory;
use App\Services\Portfolio\Asset;
use App\Services\Portfolio\Portfolio;
use App\Services\Stocks\StockPortfolio;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Net varlık ve geçmişi (ADR 0036): hesaplar, kalan taksitler, elle izlenen
 * kalemler, altın, döviz (ADR 0040) ve hisse (ADR 0078) portföyü, krediler ve elden borçlar (ADR 0043). Ölçümler ay sonları ve bugündür. Geçmiş saklanmaz; her açılışta
 * hareketlerden çıkar, sonradan düzeltilen kayıt geçmişi de düzeltir.
 */
final class NetWorth
{
    /** Yıl×12+ay cinsinden ölçüm ayları: hareket ayından ölçüm sırasına tek çıkarmayla gidilir. */
    private int $firstMonth;

    private int $last;

    public function __construct(private RateHistory $rates, private Portfolio $portfolio, private StockPortfolio $stocks, private MarketRates $current) {}

    /**
     * @return array{dates: list<string>, points: list<array{assets: int, debts: int, net: int, empty: bool}>, changes: array<int, array<string, int>>, repaid: array<int, int>, missing: list<string>, exact: bool, positions: list<Position>, converter: CurrencyConverter}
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
        $assets = [...$this->portfolio->for($userId, $dates)['assets'], ...$this->stocks->for($userId, $dates)['assets']];
        $positions = [...$this->accounts($accounts, $today), ...$this->loans($userId, $today), ...$this->people($userId, $today), ...$this->items($userId, $dates), ...array_map($this->asset(...), $assets)];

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
            // Değişimle aynı sırada; toplama girmeyen bilgi (ADR 0075).
            'repaid' => array_slice($timeline['repaid'], $start),
            'missing' => $timeline['missing'],
            'exact' => ! in_array(false, [...array_column(array_slice($converters, $start), 'exact'), ...array_column($assets, 'exact')], true),
            'positions' => array_values(array_filter($positions, fn (Position $p) => ($p->current() ?? 0) !== 0 || ($p->source === Position::ITEM && $p->current() !== null))),
            'converter' => end($converters)['converter'],
        ];
    }

    /**
     * Bugünkü değer, şu an yenilenemeyen bir fiyata mı dayanıyor? Öyleyse yaklaşıktır.
     *
     * @param  list<Position>  $positions
     */
    public function isStale(string $currency, array $positions): bool
    {
        $used = [strtolower($currency)];
        foreach ($positions as $p) {
            $used[] = $p->source === Position::PORTFOLIO ? $p->name : strtolower($p->currency);
        }

        return array_diff($used, ['try'], array_keys($this->current->current())) !== [];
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
        $in = $this->monthly(DB::table('transfers')->whereIn('to_account_id', $ids)->where('date', '<=', $until), 'to_account_id', 'to_amount_minor');
        $out = $this->monthly(DB::table('transfers')->whereIn('from_account_id', $ids)->where('date', '<=', $until), 'from_account_id', '-amount_minor');
        // Döviz bozdurma iki birimde birbirini götürmez; ayrıca okunur ki kur farkına yazılsın (ADR 0076).
        $exchanges = fn (string $column, string $amount): array => $accounts->pluck('currency')->unique()->count() < 2 ? []
            : $this->monthly(DB::table('transfers')->whereIn($column, $ids)->whereColumn('to_currency', '<>', 'currency')->where('date', '<=', $until), $column, $amount);
        $bought = $exchanges('to_account_id', 'to_amount_minor');
        $sold = $exchanges('from_account_id', '-amount_minor');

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
            $exchanged = $perPoint($bought[$id] ?? []);
            foreach ($perPoint($sold[$id] ?? []) as $k => $minor) {
                $exchanged[$k] = ($exchanged[$k] ?? 0) + $minor;
            }
            $balance = $account->opening_balance->minor;
            $balances = [];
            for ($k = 0; $k <= $this->last; $k++) {
                $balance += $moved[$k] ?? 0;
                $balances[] = $k >= $first && $k < $closed ? $balance : null;
            }
            $positions[] = new Position(Position::ACCOUNT, $account->currency, $balances, $perPoint($flows[$id] ?? []), $account->name, $account->type, $id, exchanged: $exchanged);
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
     * Krediler: bugünkü kalan anaparadan geriye yürünür. Anapara payı hesaptan
     * transferle çıktığı için ödeme net varlığı değiştirmez; yalnızca faiz azaltır.
     *
     * @return list<Position>
     */
    private function loans(int $userId, CarbonImmutable $today): array
    {
        $loans = Loan::where('user_id', $userId)->orderBy('id')->get();
        if ($loans->isEmpty()) {
            return [];
        }
        $paid = $this->monthly(
            DB::table('loan_payments')->whereIn('loan_id', $loans->modelKeys())->where('paid_on', '<=', $today->toDateString()),
            'loan_id', 'principal_minor', 'paid_on',
        );
        // Kredi eklenmeden önce ödenen taksitin transferi yoktur: o para izlenen bir hesaptan çıkmadı.
        $fromAccount = $this->monthly(
            DB::table('loan_payments')->whereIn('loan_id', $loans->modelKeys())->where('paid_on', '<=', $today->toDateString())->whereNotNull('transfer_id'),
            'loan_id', 'principal_minor', 'paid_on',
        );

        $positions = [];
        foreach ($loans as $loan) {
            $first = $this->bucket($this->month($loan->counted_from ?? $loan->opened_on));
            $later = [];
            foreach ($paid[$loan->id] ?? [] as $month => $minor) {
                $k = $this->bucket($month);
                $later[$k] = ($later[$k] ?? 0) + $minor;
            }
            $repaid = [];
            foreach ($fromAccount[$loan->id] ?? [] as $month => $minor) {
                $k = $this->bucket($month);
                if ($k >= $first) {
                    $repaid[$k] = ($repaid[$k] ?? 0) + $minor;
                }
            }
            $remaining = $loan->remaining();
            $balances = [];
            for ($k = $this->last; $k >= 0; $k--) {
                $balances[$k] = $k >= $first ? -$remaining : null;
                $remaining += $later[$k] ?? 0;
            }
            ksort($balances);
            $positions[] = new Position(Position::LOAN, (string) $loan->currency, array_values($balances), [], (string) $loan->name, 'loan', $loan->id, repaid: $repaid);
        }

        return $positions;
    }

    /**
     * Elden borç ve alacaklar, yön ve para birimi başına tek kalemde.
     *
     * @return list<Position>
     */
    private function people(int $userId, CarbonImmutable $today): array
    {
        $until = $today->toDateString();
        $opened = DB::table('personal_debts')->where('user_id', $userId)->where('opened_on', '<=', $until)
            ->groupBy('direction', 'currency', 'ym')
            ->selectRaw('direction, currency, EXTRACT(YEAR_MONTH FROM opened_on) AS ym, SUM(amount_minor) AS minor')->get();
        $returned = DB::table('personal_debt_payments')->join('personal_debts', 'personal_debts.id', '=', 'personal_debt_payments.personal_debt_id')
            ->where('personal_debts.user_id', $userId)->where('personal_debt_payments.paid_on', '<=', $until)
            ->groupBy('personal_debts.direction', 'personal_debts.currency', 'ym')
            ->selectRaw('personal_debts.direction, personal_debts.currency, EXTRACT(YEAR_MONTH FROM personal_debt_payments.paid_on) AS ym, -SUM(personal_debt_payments.amount_minor) AS minor, SUM(CASE WHEN personal_debt_payments.transfer_id IS NULL THEN 0 ELSE personal_debt_payments.amount_minor END) AS repaid')->get();

        $moves = [];
        $repaid = [];
        foreach ([...$opened, ...$returned] as $row) {
            $k = $this->bucket(intdiv((int) $row->ym, 100) * 12 + (int) $row->ym % 100);
            $moves[$row->direction][$row->currency][$k] = ($moves[$row->direction][$row->currency][$k] ?? 0) + (int) $row->minor;
            if ($row->direction === PersonalDebt::BORROWED) {
                $repaid[$row->currency][$k] = ($repaid[$row->currency][$k] ?? 0) + (int) ($row->repaid ?? 0);
            }
        }

        $positions = [];
        foreach ($moves as $direction => $byCurrency) {
            $sign = $direction === PersonalDebt::LENT ? 1 : -1;
            foreach ($byCurrency as $currency => $perPoint) {
                $first = min(array_keys($perPoint));
                $balances = [];
                $sum = 0;
                for ($k = 0; $k <= $this->last; $k++) {
                    $sum += $perPoint[$k] ?? 0;
                    $balances[] = $k >= $first ? $sign * $sum : null;
                }
                $positions[] = new Position(Position::PEOPLE, (string) $currency, $balances, [], '', (string) $direction, repaid: $sign === -1 ? $repaid[$currency] ?? [] : []);
            }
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
            // Takipten önce oluşan kâr piyasa değişimi değil, kapsama giren varlıktır.
            $invested = $cost - $asset->realised[$k] + ($asset->carried[$k] ?? 0);
            $flows[$k] = $invested - $before;
            $before = $invested;
        }

        $stock = $asset->stockId !== null;

        return new Position(
            $stock ? Position::STOCK : Position::PORTFOLIO, Currency::TRY->value,
            array_map(fn (int $quantity, int $value) => $quantity === 0 ? null : $value, $asset->quantities, $asset->values),
            $flows, $stock ? $asset->code : $asset->symbol, $stock ? 'stock' : 'portfolio', $asset->stockId, $stock ? $asset->price['day'] : null,
        );
    }

    /**
     * Aylık toplamlar.
     *
     * @param  Builder  $query
     * @param  'account_id'|'to_account_id'|'from_account_id'|'installment_plan_id'|'loan_id'  $key
     * @param  literal-string  $amount
     * @param  'date'|'paid_on'  $date
     * @return array<int, array<int, int>> Kayıt → ay (yıl×12+ay) → kuruş.
     */
    private function monthly($query, string $key, string $amount, string $date = 'date'): array
    {
        $result = [];
        $rows = $query->groupBy($key, 'ym')
            ->selectRaw("{$key} AS id, EXTRACT(YEAR_MONTH FROM {$date}) AS ym, SUM({$amount}) AS minor")->get();
        foreach ($rows as $row) {
            $result[(int) $row->id][intdiv((int) $row->ym, 100) * 12 + (int) $row->ym % 100] = (int) $row->minor;
        }

        return $result;
    }
}
