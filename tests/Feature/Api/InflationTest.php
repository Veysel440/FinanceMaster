<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Goal;
use App\Models\User;
use App\Services\Inflation\CpiGroupGuesser;
use App\Services\Inflation\CpiRates;
use App\Services\Inflation\InflationCalculator;
use App\Services\Users\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kişisel enflasyon hesabı ve API (ADR 0028). */
class InflationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    /** Pencere: 2025-12 … 2026-11 (bugün 2026-12-09). */
    private const MONTHS = ['2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        CarbonImmutable::setTestNow('2026-12-09 10:00:00');

        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, float>  $groups  grup => her ay aynı aylık oran */
    private function rates(array $groups, array $months = self::MONTHS): void
    {
        $rows = [];
        foreach ($groups as $group => $rate) {
            foreach ($months as $m) {
                $rows[] = ['group' => $group, 'period' => $m, 'monthly_change' => $rate];
            }
        }
        app(CpiRates::class)->store($rows, 'csv');
    }

    private function category(string $name, ?User $owner = null): Category
    {
        return Category::factory()->create(['user_id' => ($owner ?? $this->user)->id, 'name' => $name]);
    }

    private function spend(Category $category, int $minor, string $date, string $type = 'expense', string $currency = 'TRY', ?User $owner = null): void
    {
        $owner ??= $this->user;
        DB::table('transactions')->insert([
            'user_id' => $owner->id, 'account_id' => $currency === 'TRY' ? $this->bank->id : Account::factory()->create(['user_id' => $owner->id, 'currency' => $currency])->id,
            'category_id' => $category->id, 'type' => $type, 'amount_minor' => $minor, 'currency' => $currency, 'date' => $date,
            'description' => $category->name, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Her ay: market 600, kira 400 (ağırlık %60 / %40). */
    private function basket(): array
    {
        $market = $this->category('Market');
        $rent = $this->category('Kira');
        foreach (self::MONTHS as $m) {
            $this->spend($market, 60000, $m.'-10');
            $this->spend($rent, 40000, $m.'-01');
        }

        return [$market, $rent];
    }

    private function show(): array
    {
        return $this->actingAs($this->user)->getJson('/api/v1/inflation')->assertOk()->json('data');
    }

    public function test_without_official_data_status_is_no_data(): void
    {
        $this->basket();

        $this->assertSame('no_data', $this->show()['status']);
    }

    public function test_personal_inflation_uses_spending_weights_and_contributions_add_up(): void
    {
        $this->rates(['general' => 2.0, 'food' => 3.0, 'housing' => 1.0]);
        $this->basket();

        $data = $this->show();

        $food = 1.03 ** 12 - 1;
        $housing = 1.01 ** 12 - 1;
        $personal = (0.6 * $food + 0.4 * $housing) * 100;
        $this->assertSame('ok', $data['status']);
        $this->assertSame(['2025-12', '2026-11', 12], [$data['from'], $data['period'], $data['months']]);
        $this->assertEqualsWithDelta($personal, $data['personal']['change'], 0.01);
        $this->assertEqualsWithDelta((1.02 ** 12 - 1) * 100, $data['official']['change'], 0.01);
        $this->assertSame($data['personal']['change'], $data['personal']['annualized']);

        $groups = array_column($data['groups'], null, 'group');
        $this->assertSame(['food', 'housing'], array_column($data['groups'], 'group'));   // katkıya göre
        $this->assertEqualsWithDelta(60.0, $groups['food']['weight'], 0.001);
        $this->assertEqualsWithDelta(0.6 * $food * 100, $groups['food']['contribution'], 0.01);
        $this->assertEqualsWithDelta($data['personal']['change'], array_sum(array_column($data['groups'], 'contribution')), 0.02);
        $this->assertSame('Market', $groups['food']['categories'][0]['name']);
        $this->assertFalse($groups['food']['categories'][0]['chosen']);
        $this->assertSame('7200.00', $groups['food']['spend']);

        // Aylık seyir: ilk ay kişisel = 0,6·3 + 0,4·1 = %2,2; resmî %2.
        $this->assertCount(12, $data['series']);
        $this->assertEqualsWithDelta(2.2, $data['series'][0]['personal'], 0.001);
        $this->assertEqualsWithDelta(2.0, $data['series'][0]['official'], 0.001);
    }

    public function test_missing_group_rate_falls_back_to_general(): void
    {
        $this->rates(['general' => 2.0]);   // gıda ve konut oranı yok
        $this->basket();

        $data = $this->show();

        $this->assertEqualsWithDelta($data['official']['change'], $data['personal']['change'], 0.001);
    }

    public function test_user_choice_overrides_the_guess_and_can_be_reset(): void
    {
        $this->rates(['general' => 2.0, 'food' => 3.0, 'housing' => 1.0, 'restaurants' => 5.0]);
        [$market] = $this->basket();

        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$market->id}", ['cpi_group' => 'restaurants'])
            ->assertOk()->assertJsonPath('data.cpi_group', 'restaurants');
        $groups = array_column($this->show()['groups'], null, 'group');
        $this->assertArrayHasKey('restaurants', $groups);
        $this->assertTrue($groups['restaurants']['categories'][0]['chosen']);

        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$market->id}", ['cpi_group' => null])->assertOk();
        $this->assertArrayHasKey('food', array_column($this->show()['groups'], null, 'group'));
        $this->assertDatabaseCount('category_cpi_groups', 0);
    }

    public function test_category_choice_is_validated_and_scoped_to_the_owner(): void
    {
        $own = $this->category('Market');
        $other = User::factory()->create();
        $foreign = $this->category('Gizli', $other);
        $default = Category::factory()->create(['user_id' => null, 'is_default' => true, 'name' => 'Ortak']);

        $this->putJson("/api/v1/inflation/categories/{$own->id}", ['cpi_group' => 'food'])->assertUnauthorized();
        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$own->id}", ['cpi_group' => 'yok'])
            ->assertUnprocessable()->assertJsonValidationErrors('cpi_group');
        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$own->id}", [])
            ->assertUnprocessable()->assertJsonValidationErrors('cpi_group');
        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$foreign->id}", ['cpi_group' => 'food'])->assertNotFound();
        $this->actingAs($this->user)->putJson('/api/v1/inflation/categories/999999', ['cpi_group' => 'food'])->assertNotFound();
        $this->actingAs($this->user)->putJson("/api/v1/inflation/categories/{$default->id}", ['cpi_group' => 'health'])->assertOk();

        // Ortak kategori seçimi yalnızca bu kullanıcıya yazılır.
        $this->assertDatabaseHas('category_cpi_groups', ['user_id' => $this->user->id, 'category_id' => $default->id, 'cpi_group' => 'health']);
        $this->assertDatabaseMissing('category_cpi_groups', ['category_id' => $foreign->id]);
    }

    public function test_only_own_spending_in_the_main_currency_counts(): void
    {
        $this->rates(['general' => 2.0, 'food' => 3.0, 'housing' => 1.0, 'transport' => 10.0]);
        $this->basket();
        $fuel = $this->category('Benzin');
        $other = User::factory()->create();
        foreach (self::MONTHS as $m) {
            $this->spend($fuel, 999999, $m.'-05', currency: 'USD');        // başka para birimi
            $this->spend($this->category('Benzin '.$m, $other), 999999, $m.'-05', owner: $other);   // başka kullanıcı
        }
        $this->spend($fuel, 999999, '2026-12-01');   // pencere dışı (bu ay)

        $this->assertSame(['food', 'housing'], array_column($this->show()['groups'], 'group'));
    }

    public function test_insufficient_history_still_returns_official_rate_and_plans(): void
    {
        $this->rates(['general' => 2.0]);
        $market = $this->category('Market');
        $this->spend($market, 50000, '2026-10-01');
        $this->spend($market, 50000, '2026-11-01');

        $data = $this->show();

        $this->assertSame('insufficient', $data['status']);
        $this->assertSame(2, $data['expense_months']);
        $this->assertNull($data['personal']);
        $this->assertNotNull($data['official']);
        $this->assertEqualsWithDelta($data['official']['annualized'], $data['plans']['expected_annual'], 0.001);
    }

    public function test_short_window_is_annualized(): void
    {
        $this->rates(['general' => 1.0], array_slice(self::MONTHS, -6));
        $this->basket();

        $data = $this->show();

        $this->assertSame(6, $data['months']);
        $this->assertEqualsWithDelta((1.01 ** 6 - 1) * 100, $data['official']['change'], 0.01);
        $this->assertEqualsWithDelta((1.01 ** 12 - 1) * 100, $data['official']['annualized'], 0.01);
    }

    public function test_purchasing_power_deflates_income_with_personal_prices(): void
    {
        $this->rates(['general' => 2.0]);
        $this->basket();
        $salary = $this->category('Maaş');
        foreach (self::MONTHS as $i => $m) {
            $this->spend($salary, $i < 6 ? 1000000 : 1100000, $m.'-15', 'income');
        }

        $data = $this->show();
        $p = $data['purchasing'];
        // Sepet de %2 artar: 10.000 × 1,02^12 = 12.682,42 (oran baz puana yuvarlanır); son 3 ay 11.000.
        $this->assertSame(['base' => '10000.00', 'needed' => '12682.00', 'current' => '11000.00', 'gap' => '-1682.00'], $data['threshold']);

        $this->assertCount(12, $p['months']);
        $this->assertSame('10000.00', $p['months'][0]['income']);
        $this->assertSame(number_format(10000 / 1.02, 2, '.', ''), $p['months'][0]['income_real']);
        $this->assertEqualsWithDelta(10.0, $p['income_change']['nominal'], 0.001);
        // Fiyatlar ilk 3 ay ortalamasından son 3 ay ortalamasına 1,02^9 artar.
        $this->assertEqualsWithDelta((1.10 / 1.02 ** 9 - 1) * 100, $p['income_change']['real'], 0.01);
        $this->assertEqualsWithDelta(1000 / 1.02 ** 12, $p['value_of_1000'], 0.01);
    }

    public function test_goals_are_inflated_to_their_due_date(): void
    {
        $this->rates(['general' => 2.0]);
        $this->basket();
        $goal = Goal::factory()->create([
            'user_id' => $this->user->id, 'title' => 'Ev', 'target_amount' => '120000', 'current_amount' => '20000',
            'currency' => 'TRY', 'end_date' => '2027-12-09',
        ]);
        Goal::factory()->create(['user_id' => $this->user->id, 'end_date' => '2026-11-01', 'currency' => 'TRY']);   // vadesi geçmiş
        Goal::factory()->create(['user_id' => $this->user->id, 'end_date' => '2027-03-01', 'currency' => 'TRY'])
            ->forceFill(['archived_at' => now()])->save();                                                       // arşivde (ADR 0032)
        $half = Goal::factory()->create([
            'user_id' => $this->user->id, 'title' => 'Tatil', 'target_amount' => '10000', 'current_amount' => '0',
            'currency' => 'TRY', 'end_date' => '2027-06-09',
        ]);

        $plans = $this->show()['plans'];

        $annual = 1.02 ** 12 - 1;
        $this->assertCount(2, $plans['goals']);
        // 6 ay kala: yarım yıllık enflasyon, (1 + π)^(6/12).
        $this->assertSame([$half->id, 6], [$plans['goals'][0]['id'], $plans['goals'][0]['months_left']]);
        $this->assertSame(number_format(ceil(1000000 * (1 + $annual) ** 0.5) / 100, 2, '.', ''), $plans['goals'][0]['inflated_target']);
        $g = $plans['goals'][1];
        $this->assertSame([$goal->id, 12], [$g['id'], $g['months_left']]);
        $inflated = (int) ceil(12000000 * (1 + $annual));
        $this->assertSame(number_format($inflated / 100, 2, '.', ''), $g['inflated_target']);
        $this->assertSame('8333.34', $g['monthly']);
        $this->assertSame(number_format(ceil(($inflated - 2000000) / 12) / 100, 2, '.', ''), $g['monthly_inflated']);
    }

    public function test_budget_suggestions_follow_the_group_rate_and_skip_planned_months(): void
    {
        $this->rates(['general' => 2.0, 'food' => 4.0]);
        [$market, $rent] = $this->basket();
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $market->id, 'amount' => '9000', 'month' => '2026-12-01']);
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $rent->id, 'amount' => '20000', 'month' => '2026-12-01']);
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $rent->id, 'amount' => '21000', 'month' => '2027-01-01']);
        // Kafe (lokanta grubu, oranı yok → genel %2): 1.001 × 1,02 = 1.021,02 → 10 birime yukarı: 1.030.
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->category('Kafe')->id, 'amount' => '1001', 'month' => '2026-12-01']);

        $budgets = $this->show()['plans']['budgets'];

        $this->assertCount(2, $budgets);   // kira için gelecek ay zaten planlı
        $this->assertSame(['Kafe', 'restaurants', '1001.00', '1030.00'], [$budgets[0]['category'], $budgets[0]['group'], $budgets[0]['limit'], $budgets[0]['suggested']]);
        $this->assertSame(['Market', 'food', '9000.00', '9360.00', '2027-01'], [
            $budgets[1]['category'], $budgets[1]['group'], $budgets[1]['limit'], $budgets[1]['suggested'], $budgets[1]['month'],
        ]);
    }

    public function test_budget_suggestion_is_exact_where_floating_point_rounded_one_step_up(): void
    {
        $this->rates(['general' => 0.35]);
        [$market] = $this->basket();
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $market->id, 'amount' => '20000', 'month' => '2026-12-01']);

        // 20.000 × 1,0035 = 20.070 tam; kayan noktada 20.070,000…4 → 20.080 oluyordu.
        $budget = $this->show()['plans']['budgets'][0];
        $this->assertSame(['20070.00', 0.35], [$budget['suggested'], $budget['monthly_rate']]);
    }

    public function test_profile_reflects_new_data_after_import(): void
    {
        $this->rates(['general' => 2.0]);
        $this->basket();
        $before = $this->show()['official']['change'];

        $this->rates(['general' => 3.0]);

        $this->assertNotEquals($before, $this->show()['official']['change']);
    }

    public function test_profile_runs_in_a_fixed_number_of_queries(): void
    {
        $this->rates(['general' => 2.0, 'food' => 3.0]);
        $this->basket();
        $this->actingAs($this->user);   // sayfadaki gibi: dönem kuralı oturumdaki kullanıcıdan okunur (ADR 0039)
        app(InflationCalculator::class)->profile($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-09'));   // önbelleği ısıt

        DB::enableQueryLog();
        app(InflationCalculator::class)->profile($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-09'));

        // Beşi hesap için, biri bölünmüş işlemlerin payları için (ADR 0038).
        $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
    }

    public function test_account_erasure_removes_inflation_data(): void
    {
        [$market] = $this->basket();
        DB::table('category_cpi_groups')->insert(['user_id' => $this->user->id, 'category_id' => $market->id, 'cpi_group' => 'food']);
        DB::table('inflation_notices')->insert(['user_id' => $this->user->id, 'period' => '2026-11-01']);

        app(AccountEraser::class)->erase($this->user);

        $this->assertDatabaseCount('category_cpi_groups', 0);
        $this->assertDatabaseCount('inflation_notices', 0);
    }

    public function test_category_names_are_guessed_into_groups(): void
    {
        $cases = [
            'Market' => 'food', 'GIDA' => 'food', 'Süt ürünleri' => 'food', 'Kira' => 'housing', 'Doğalgaz' => 'housing',
            'Su faturası' => 'housing', 'Kafe' => 'restaurants', 'İnternet' => 'communication', 'Ulaşım' => 'transport',
            'Akaryakıt' => 'transport', 'Sağlık' => 'health', 'Eczane' => 'health', 'Eğlence' => 'recreation',
            'Giyim' => 'clothing', 'Eğitim' => 'education', 'Kuaför' => 'personal_care', 'Kasko' => 'insurance_finance',
            'Ev' => 'furnishing', 'Maaş' => 'general', 'Diğer' => 'general', '' => 'general',
            // Kısa anahtarlar ("su", "ev") yalnızca tam sözcükte eşleşir.
            'Sushi' => 'general', 'Evcil hayvan' => 'recreation', 'Hatıra' => 'general',
        ];

        foreach ($cases as $name => $group) {
            $this->assertSame($group, CpiGroupGuesser::guess($name)->value, $name);
        }
    }

    public function test_daily_totals_fold_into_the_same_monthly_figures_as_sql(): void
    {
        // Veritabanı güne göre gruplar, PHP aya katlar: ay sınırı, aynı gün
        // birden çok kayıt ve gelir doğru toplanmalı.
        $this->rates(['general' => 2.0]);
        $market = $this->category('Market');
        $rent = $this->category('Kira');
        $salary = $this->category('Maaş');
        $days = ['-01', '-01', '-15', '-28'];
        foreach (self::MONTHS as $i => $m) {
            foreach ($days as $j => $d) {
                $this->spend($market, 1000 + $i * 10 + $j, $m.$d);
                $this->spend($rent, 30000 + $i, $m.'-01');
                $this->spend($salary, 50000 + $j, $m.$d, 'income');
            }
            $last = CarbonImmutable::parse($m.'-01')->endOfMonth()->toDateString();
            $this->spend($market, 777, $last);
        }
        // Pencere dışı ve başka para birimi sayılmaz.
        $this->spend($market, 999999, '2025-11-30');
        $this->spend($market, 999999, '2026-12-01');
        $this->spend($market, 999999, '2026-05-05', 'expense', 'USD');

        $profile = app(InflationCalculator::class)->profile($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-09'));

        $expected = [];
        foreach (DB::table('transactions')->where('user_id', $this->user->id)->where('currency', 'TRY')
            ->whereBetween('date', ['2025-12-01', '2026-11-30'])->get(['type', 'date', 'amount_minor']) as $t) {
            $expected[substr((string) $t->date, 0, 7)][$t->type] = ($expected[substr((string) $t->date, 0, 7)][$t->type] ?? 0) + (int) $t->amount_minor;
        }
        foreach ($profile['purchasing']['months'] as $row) {
            $this->assertSame($expected[$row['period']]['expense'], $row['expense_minor'], $row['period']);
            $this->assertSame($expected[$row['period']]['income'], $row['income_minor'], $row['period']);
        }
        $spend = array_sum(array_map(fn ($g) => $g['spend_minor'], $profile['groups']));
        $this->assertSame(array_sum(array_column($expected, 'expense')), $spend);
        $categories = collect($profile['groups'])->flatMap(fn ($g) => $g['categories'])->pluck('spend_minor', 'name');
        $this->assertSame(DB::table('transactions')->where('category_id', $rent->id)->sum('amount_minor'), (string) $categories['Kira']);
    }

    public function test_window_cache_follows_new_rates_in_the_same_process(): void
    {
        // Toplu bildirimde aynı hesaplayıcı tekrar kullanılır: yeni oran yazılınca
        // bellekteki pencere de yenilenmeli.
        $this->basket();
        $this->rates(['general' => 2.0]);
        $calculator = app(InflationCalculator::class);
        $before = $calculator->summaries([$this->user->id => 'TRY'])[$this->user->id];

        $this->rates(['general' => 3.0]);
        $after = $calculator->summaries([$this->user->id => 'TRY'])[$this->user->id];

        $this->assertEqualsWithDelta((1.02 ** 12 - 1) * 100, $before['official']['change'], 0.001);
        $this->assertEqualsWithDelta((1.03 ** 12 - 1) * 100, $after['official']['change'], 0.001);
    }

    public function test_unchanged_rates_are_not_rewritten_and_keep_the_cache(): void
    {
        $cpi = app(CpiRates::class);
        $rows = [['group' => 'general', 'period' => '2026-10', 'monthly_change' => '2.5'], ['group' => 'food', 'period' => '2026-10', 'monthly_change' => 1.25]];

        $this->assertSame(2, $cpi->store($rows, 'evds'));
        $version = $cpi->version();
        $updated = DB::table('cpi_rates')->where('group', 'general')->value('updated_at');

        $this->travel(1)->hours();
        $this->assertSame(0, $cpi->store($rows, 'evds'));                    // aynı değerler
        $this->assertSame($version, $cpi->version());                        // önbellek düşmez
        $this->assertSame($updated, DB::table('cpi_rates')->where('group', 'general')->value('updated_at'));

        $rows[1]['monthly_change'] = '1,3';
        $rows[] = ['group' => 'housing', 'period' => '2026-10', 'monthly_change' => 4];
        $this->assertSame(2, $cpi->store($rows, 'csv'));                     // biri değişti, biri yeni
        $this->assertSame($version + 1, $cpi->version());
        $this->assertSame(['evds', 'csv', 'csv'], [
            DB::table('cpi_rates')->where('group', 'general')->value('source'),
            DB::table('cpi_rates')->where('group', 'food')->value('source'),
            DB::table('cpi_rates')->where('group', 'housing')->value('source'),
        ]);
        $this->assertSame(3, DB::table('cpi_rates')->count());               // hiçbir satır silinmez
    }

    public function test_ledger_query_reads_only_the_covering_index(): void
    {
        $columns = collect(DB::connection()->getSchemaBuilder()->getIndexes('transactions'))
            ->firstWhere('name', 'transactions_user_class_cover_index')['columns'] ?? null;

        $this->assertSame(['user_id', 'currency', 'date', 'type', 'category_id', 'expense_class', 'loan_id', 'amount_minor'], $columns);
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $plan = DB::selectOne("EXPLAIN select t.user_id, t.currency, t.date, t.type, t.category_id, SUM(t.amount_minor) total
                from transactions t where t.type in ('income','expense') and t.date between '2025-12-01' and '2026-11-30' and t.user_id = ? and t.currency = 'TRY'
                group by t.user_id, t.currency, t.date, t.type, t.category_id", [$this->user->id]);
            $this->assertSame('transactions_user_class_cover_index', $plan->key);
            // Tabloya hiç gidilmez: gereken her sütun dizinde.
            $this->assertStringContainsString('Using index', preg_replace('/Using index condition/', '', (string) $plan->Extra));
        }
    }
}
