<?php

namespace Tests\Feature;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\NetWorthItem;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\NetWorth\NetWorth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Net varlık geçmişi veritabanındaki hareketlerden doğru çıkıyor mu? */
class NetWorthHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    private function account(string $opening, string $created, string $currency = 'TRY', string $type = 'bank'): Account
    {
        $a = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => $opening, 'currency' => $currency, 'type' => $type]);
        $a->forceFill(['created_at' => $created.' 09:00:00'])->save();

        return $a;
    }

    private function move(Account $a, string $type, string $amount, string $date): Transaction
    {
        return Transaction::create(['user_id' => $this->user->id, 'account_id' => $a->id, 'category_id' => $this->category->id, 'type' => $type, 'amount' => $amount, 'date' => $date]);
    }

    private function rate(string $symbol, string $day, int $buy): void
    {
        DB::table('market_rate_days')->insert(['symbol' => $symbol, 'day' => $day, 'buy' => $buy]);
    }

    private function history(int $months = 3): array
    {
        return app(NetWorth::class)->for($this->user->id, 'TRY', $months);
    }

    /** @return array<string, int> Gün → net. */
    private function nets(array $h): array
    {
        return array_combine($h['dates'], array_column($h['points'], 'net'));
    }

    public function test_balances_are_rebuilt_at_month_ends(): void
    {
        $a = $this->account('1000', '2026-09-01');
        $this->move($a, 'income', '500', '2026-10-31');
        $this->move($a, 'expense', '200', '2026-11-01');
        $this->move($a, 'expense', '50', '2026-12-16');
        $this->move($a, 'expense', '999', '2026-12-17'); // Yarın: daha olmadı.

        $h = $this->history();
        $this->assertSame(['2026-09-30' => 100000, '2026-10-31' => 150000, '2026-11-30' => 130000, '2026-12-16' => 125000], $this->nets($h));
        $this->assertSame([50000, -20000, -5000], array_column($h['changes'], 'savings'));
        $this->assertSame([0, 0, 0], array_column($h['changes'], 'scope'));
    }

    public function test_history_starts_with_the_first_record(): void
    {
        $a = $this->account('1000', '2026-12-10');
        $this->assertSame(['2026-12-16' => 100000], $this->nets($this->history(12)));

        // Geriye dönük kayıt hesabı o aya taşır.
        $this->move($a, 'income', '10', '2026-11-05');
        $this->assertSame(['2026-11-30' => 101000, '2026-12-16' => 101000], $this->nets($this->history(12)));
    }

    public function test_transfers_between_own_accounts_change_nothing(): void
    {
        $a = $this->account('1000', '2026-09-01');
        $b = $this->account('0', '2026-12-01');
        Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => Money::of('400', Currency::TRY), 'date' => '2026-12-05']);

        $h = $this->history();
        $this->assertSame(100000, end($h['points'])['net']);
        $this->assertSame(0, array_sum(array_merge(...array_map('array_values', $h['changes']))));
    }

    public function test_archived_account_counts_until_it_was_closed(): void
    {
        $a = $this->account('1000', '2026-09-01');
        $this->account('300', '2026-09-01');
        $a->forceFill(['archived_at' => '2026-11-20 10:00:00'])->save();

        $h = $this->history();
        $this->assertSame([130000, 130000, 30000, 30000], array_values($this->nets($h)));
        $this->assertSame(-100000, $h['changes'][1]['scope']);
        $this->assertCount(1, $h['positions']);
    }

    public function test_installment_debt_appears_on_purchase_and_shrinks_as_it_is_posted(): void
    {
        $card = $this->account('0', '2026-09-01', type: 'credit_card');
        app(SaveInstallmentPlan::class)->create($this->user->id, [
            'account_id' => $card->id, 'category_id' => $this->category->id, 'amount' => '6000', 'installment_count' => 6, 'purchase_date' => '2026-10-10', 'description' => 'Telefon',
        ]);

        $h = $this->history();
        // Borç alındığı gün tam yazılır; taksit düşünce borç yalnızca yer değiştirir.
        $this->assertSame([0, -600000, -600000, -600000], array_values($this->nets($h)));
        $this->assertSame(-600000, $h['changes'][0]['savings'] + $h['changes'][0]['installments']);
        $this->assertSame(-end($h['points'])['net'], end($h['points'])['debts']);

        InstallmentPlan::sole()->update(['status' => InstallmentPlan::CANCELLED]);
        $this->assertGreaterThan(-600000, array_values($this->nets($this->history()))[3]);
    }

    public function test_early_payoff_only_moves_the_debt(): void
    {
        $card = $this->account('0', '2026-09-01', type: 'credit_card');
        $plans = app(SaveInstallmentPlan::class);
        $plan = $plans->create($this->user->id, ['account_id' => $card->id, 'category_id' => $this->category->id, 'amount' => '6000', 'installment_count' => 6, 'purchase_date' => '2026-10-10']);
        $before = $this->nets($this->history());
        $plans->close($plan);
        $this->assertSame($before, $this->nets($this->history()));
    }

    public function test_account_without_an_opening_time_counts_from_the_start(): void
    {
        $this->account('10', '2026-12-01')->forceFill(['created_at' => null])->saveQuietly();
        Account::query()->update(['created_at' => null]);
        $this->assertSame([1000, 1000, 1000, 1000], array_values($this->nets($this->history())));
    }

    public function test_manual_items_use_the_last_known_value_and_stop_when_closed(): void
    {
        $car = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'Araba', 'kind' => 'vehicle', 'currency' => 'TRY']);
        $car->values()->createMany([
            ['valued_on' => '2026-11-15', 'amount_minor' => 90000000],
            ['valued_on' => '2026-10-01', 'amount_minor' => 80000000],
        ]);
        $loan = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'Kredi', 'kind' => 'loan', 'currency' => 'TRY']);
        $loan->values()->create(['valued_on' => '2026-10-01', 'amount_minor' => 20000000]);

        $h = $this->history();
        $this->assertSame(['2026-10-31' => 60000000, '2026-11-30' => 70000000, '2026-12-16' => 70000000], $this->nets($h));
        $this->assertSame(10000000, $h['changes'][0]['valuation']);

        $car->update(['closed_on' => '2026-12-16']);
        $h = $this->history();
        $this->assertSame([-20000000, -90000000], [end($h['points'])['net'], end($h['changes'])['scope']]);
    }

    /** Toplu okuma ile modelin kendi hesabı her günde aynı sonucu verir. */
    public function test_item_balances_match_the_model_for_random_values(): void
    {
        $rng = new Randomizer(new Mt19937(7));
        for ($i = 0; $i < 25; $i++) {
            $day = fn () => CarbonImmutable::parse('2026-06-01')->addDays($rng->getInt(0, 198))->toDateString();
            $item = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'K', 'kind' => $i % 2 ? 'loan' : 'home', 'currency' => 'TRY', 'closed_on' => $i % 3 ? null : $day()]);
            foreach (array_unique(array_map($day, range(1, 6))) as $date) {
                $item->values()->create(['valued_on' => $date, 'amount_minor' => $rng->getInt(0, 99999)]);
            }
        }
        $h = $this->history(6);
        $items = NetWorthItem::with('values')->get();
        foreach ($h['dates'] as $k => $date) {
            $this->assertSame($items->sum(fn (NetWorthItem $i) => $i->valueOn(CarbonImmutable::parse($date))), $h['points'][$k]['net'], $date);
        }
    }

    public function test_foreign_money_uses_the_rate_of_its_day(): void
    {
        $this->account('1000', '2026-09-01', 'USD');
        $this->rate('usd', '2026-10-30', 400000);
        $this->rate('usd', '2026-11-30', 450000);
        $this->rate('usd', '2026-12-16', 500000);

        $h = $this->history();
        $this->assertSame([4000000, 4000000, 4500000, 5000000], array_values($this->nets($h)));
        $this->assertSame([0, 500000, 500000], array_column($h['changes'], 'fx'));
        // Eylül sonunun kuru bilinmiyor; en yakını kullanıldı ve söylendi.
        $this->assertFalse($h['exact']);
        $this->rate('usd', '2026-09-30', 390000);
        $this->assertTrue($this->history()['exact']);
    }

    public function test_missing_rates_leave_the_currency_out(): void
    {
        $this->account('1000', '2026-09-01', 'USD');
        $this->account('10', '2026-09-01');
        $h = $this->history();
        $this->assertSame([['USD'], 1000], [$h['missing'], end($h['points'])['net']]);
    }

    public function test_other_users_are_not_counted(): void
    {
        $this->account('10', '2026-09-01');
        $other = User::factory()->create();
        Account::factory()->create(['user_id' => $other->id, 'opening_balance' => '99999']);
        NetWorthItem::create(['user_id' => $other->id, 'name' => 'Ev', 'kind' => 'home', 'currency' => 'TRY'])
            ->values()->create(['valued_on' => '2026-10-01', 'amount_minor' => 1]);
        $this->assertSame(1000, end($this->history()['points'])['net']);
    }

    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 8) as $seed) {
            yield 'tohum '.$seed => [$seed];
        }
    }

    /** Rastgele veride her ölçüm, o günün bakiyesini tek tek toplayan hesapla ve bugünkü hesap bakiyesiyle aynı olmalı. */
    #[DataProvider('seeds')]
    public function test_matches_a_plain_sum_up_to_each_date(int $seed): void
    {
        $rng = new Randomizer(new Mt19937($seed));
        $start = CarbonImmutable::parse('2025-10-01');
        $day = fn () => $start->addDays($rng->getInt(0, 460))->toDateString();
        $accounts = [];
        for ($i = 0; $i < 4; $i++) {
            $accounts[] = $this->account((string) $rng->getInt(-2000, 9000), '2025-10-01');
        }
        for ($i = 0; $i < 60; $i++) {
            $this->move($accounts[$rng->getInt(0, 3)], $rng->getInt(0, 1) ? 'income' : 'expense', $rng->getInt(1, 900).'.'.$rng->getInt(10, 99), $day());
        }
        for ($i = 0; $i < 15; $i++) {
            $from = $rng->getInt(0, 3);
            Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $accounts[$from]->id, 'to_account_id' => $accounts[($from + 1) % 4]->id, 'amount' => Money::of($rng->getInt(1, 500), Currency::TRY), 'date' => $day()]);
        }

        $h = $this->history(12);
        $this->assertCount(13, $h['dates']);
        foreach ($h['dates'] as $k => $date) {
            $assets = $debts = 0;
            foreach ($accounts as $a) {
                $b = $a->opening_balance->minor
                    + (int) Transaction::where('account_id', $a->id)->where('type', 'income')->where('date', '<=', $date)->sum('amount_minor')
                    - (int) Transaction::where('account_id', $a->id)->where('type', 'expense')->where('date', '<=', $date)->sum('amount_minor')
                    + (int) Transfer::where('to_account_id', $a->id)->where('date', '<=', $date)->sum('amount_minor')
                    - (int) Transfer::where('from_account_id', $a->id)->where('date', '<=', $date)->sum('amount_minor');
                $b > 0 ? $assets += $b : $debts -= $b;
            }
            $this->assertSame([$assets, $debts], [$h['points'][$k]['assets'], $h['points'][$k]['debts']], $date);
        }
        $this->assertSame(app(AccountService::class)->listFor($this->user->id)->sum(fn ($a) => $a->balance->minor), end($h['points'])['net']);
        foreach ($h['changes'] as $change) {
            $this->assertSame([0, 0], [$change['scope'], $change['fx']]);
        }
    }
}
