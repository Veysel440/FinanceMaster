<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Planning\Scenarios\ChangeKind;
use App\View\ChartScale;
use App\View\ScenarioChart;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Senaryolar: şablonlar, değişiklik formu, sonuç, sınırlar, yetki ve gizlilik. */
class ScenarioPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private RecurringRule $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->salary = $this->rule('Maaş', 'income', '5000', '2027-01-01');
        $this->rule('Kira', 'expense', '3000', '2027-01-02');
    }

    private function rule(string $description, string $type, string $amount, string $start, ?Account $account = null): RecurringRule
    {
        $account ??= $this->bank;

        return RecurringRule::create([
            'user_id' => $account->user_id, 'account_id' => $account->id, 'category_id' => Category::factory()->create(['user_id' => $account->user_id])->id,
            'type' => $type, 'amount' => $amount, 'description' => $description, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start,
        ]);
    }

    private function scenario(?User $user = null, string $currency = 'TRY'): Scenario
    {
        return Scenario::create(['user_id' => ($user ?? $this->user)->id, 'name' => 'Deneme', 'currency' => $currency]);
    }

    private function send(string $method, string $url, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    private function addChange(Scenario $s, array $data): TestResponse
    {
        return $this->send('POST', route('scenarios.changes.store', $s->id), $data);
    }

    // --- Liste ve şablonlar ---

    public function test_empty_list_offers_the_form(): void
    {
        $this->actingAs($this->user)->get('/scenarios')->assertOk()
            ->assertSee('Henüz senaryon yok')->assertSee('İşten ayrılırsam');
    }

    public function test_job_loss_template_stops_the_largest_income_for_three_months(): void
    {
        $this->rule('Ek gelir', 'income', '900', '2026-12-20');
        $this->send('POST', '/scenarios', ['template' => 'job_loss', 'currency' => 'TRY'])->assertRedirect();

        $s = Scenario::with('adjustments')->sole();
        $this->assertSame('İşten ayrılırsam', $s->name);
        $c = $s->adjustments->sole();
        $this->assertSame([ChangeKind::RuleStop, $this->salary->id, 3, '2027-01-01'], [$c->kind, $c->recurring_rule_id, $c->months, $c->starts_on->toDateString()]);
    }

    public function test_income_template_without_income_creates_an_empty_scenario(): void
    {
        $this->salary->delete();
        $this->send('POST', '/scenarios', ['template' => 'raise', 'currency' => 'TRY'])->assertRedirect();
        $this->assertSame(0, Scenario::sole()->adjustments()->count());
    }

    public function test_purchase_template_opens_the_form_with_the_right_kind(): void
    {
        $r = $this->send('POST', '/scenarios', ['template' => 'loan', 'name' => 'Araba kredisi', 'currency' => 'TRY']);
        $s = Scenario::sole();
        $r->assertRedirect(route('scenarios.show', ['scenario' => $s->id, 'tur' => 'monthly_out']));
        $this->actingAs($this->user)->get(route('scenarios.show', ['scenario' => $s->id, 'tur' => 'monthly_out']))
            ->assertSee('Araba kredisi')->assertSee('<option value="monthly_out" data-fields="amount months" selected', false);
    }

    public function test_currency_must_belong_to_an_open_account(): void
    {
        $this->send('POST', '/scenarios', ['template' => 'blank', 'currency' => 'USD'])->assertSessionHasErrors('currency');
        $this->send('POST', '/scenarios', ['template' => 'kotu', 'currency' => 'TRY'])->assertSessionHasErrors('template');
        $this->assertSame(0, Scenario::count());
    }

    public function test_list_shows_plan_and_scenarios_side_by_side(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => ChangeKind::OnceOut, 'amount_minor' => 2000000, 'starts_on' => '2026-12-15']);

        // Plan: 10.000 + 12 × 2.000 = 34.000 (10 Aralık 2027'ye kadar 12 maaş, 12 kira... 1 ve 2 Ocak–Aralık).
        $this->actingAs($this->user)->get('/scenarios')->assertOk()
            ->assertSeeInOrder(['Mevcut plan', 'Karşılanıyor', '₺34.000,00', 'Deneme', 'Yetmiyor', '₺14.000,00', '-₺10.000,00', '-₺20.000,00']);
    }

    // --- Senaryo sayfası ---

    public function test_scenario_page_answers_when_and_how_much(): void
    {
        $s = $this->scenario();
        $this->addChange($s, ['kind' => 'once_out', 'label' => 'Araba peşinatı', 'amount' => '15.000,00', 'starts_on' => '2026-12-20'])
            ->assertRedirect(route('scenarios.show', $s->id));
        $this->assertSame(1500000, ScenarioChange::sole()->amount_minor);

        // Ay sonu kira sonrası 10.000 + 2.000 × ay ≥ 15.000: 3. ayın kirasından (2 Mart) sonra en az 16.000;
        // 1 Mart'ta 19.000 ve ertesi gün 16.000 → en erken gün 1 Mart.
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertOk()
            ->assertSee('Araba peşinatı')
            ->assertSee('en çok ₺10.000,00 harcayabilirsin')
            ->assertSee('en erken gün: 1 Mart 2027.')
            ->assertSee('Bakiyen 20 Aralık 2026 tarihinde eksiye düşüyor.');
    }

    public function test_orphaned_change_is_kept_but_marked(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => ChangeKind::RuleStop, 'recurring_rule_id' => $this->salary->id, 'starts_on' => '2026-12-10']);
        $this->salary->delete();

        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertOk()->assertSee('Bağlı düzenli işlem silinmiş');
    }

    public function test_closing_the_account_does_not_break_the_scenario(): void
    {
        $s = $this->scenario();
        $this->bank->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->user)->get('/scenarios')->assertOk()->assertSee('Bu para biriminde açık hesap yok');
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertOk()->assertSee('Bu para biriminde açık hesap yok');
    }

    public function test_range_is_limited_to_known_values(): void
    {
        $s = $this->scenario();
        $this->actingAs($this->user)->get(route('scenarios.show', ['scenario' => $s->id, 'ay' => 24]))->assertSee('10 Aralık 2028');
        $this->actingAs($this->user)->get(route('scenarios.show', ['scenario' => $s->id, 'ay' => 9999]))->assertOk()->assertSee('10 Aralık 2027');
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id).'?ay[]=1&tur[]=x&duzenle[]=1')->assertOk();
    }

    public function test_nothing_real_is_written(): void
    {
        $s = $this->scenario();
        $before = [Transaction::count(), RecurringRule::all()->toArray(), $this->bank->fresh()->toArray()];
        $this->addChange($s, ['kind' => 'rule_amount', 'recurring_rule_id' => $this->salary->id, 'amount' => '9000', 'starts_on' => '2026-12-10']);
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertOk();

        $this->assertSame($before, [Transaction::count(), RecurringRule::all()->toArray(), $this->bank->fresh()->toArray()]);
    }

    // --- Değişiklik formu ---

    public function test_direction_gives_the_sign_and_unused_fields_are_dropped(): void
    {
        $s = $this->scenario();
        $this->addChange($s, [
            'kind' => 'spending', 'direction' => 'down', 'percent' => '20', 'starts_on' => '2026-12-10',
            'amount' => 'abc', 'recurring_rule_id' => '999999', 'months' => '',
        ])->assertSessionHasNoErrors();

        $c = ScenarioChange::sole();
        $this->assertSame([-20, null, null, null], [$c->percent, $c->amount_minor, $c->recurring_rule_id, $c->months]);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidChanges(): iterable
    {
        $base = ['starts_on' => '2026-12-20'];
        yield 'tür yok' => [$base, 'kind'];
        yield 'bilinmeyen tür' => [[...$base, 'kind' => 'hack'], 'kind'];
        yield 'dizi tür' => [[...$base, 'kind' => ['once_out']], 'kind'];
        yield 'tutar yok' => [[...$base, 'kind' => 'once_out'], 'amount'];
        yield 'sıfır tutar' => [[...$base, 'kind' => 'once_out', 'amount' => '0'], 'amount'];
        yield 'eksi tutar' => [[...$base, 'kind' => 'monthly_in', 'amount' => '-5'], 'amount'];
        yield 'dev tutar' => [[...$base, 'kind' => 'once_in', 'amount' => '99999999999999999999'], 'amount'];
        yield 'geçmiş tarih' => [['starts_on' => '2026-12-09', 'kind' => 'once_out', 'amount' => '5'], 'starts_on'];
        yield 'çok uzak tarih' => [['starts_on' => '2028-12-11', 'kind' => 'once_out', 'amount' => '5'], 'starts_on'];
        yield 'bozuk tarih' => [['starts_on' => '2026-02-31', 'kind' => 'once_out', 'amount' => '5'], 'starts_on'];
        yield 'yön yok' => [[...$base, 'kind' => 'spending', 'percent' => '5'], 'direction'];
        yield 'yüzdeden fazla azalış' => [[...$base, 'kind' => 'spending', 'direction' => 'down', 'percent' => '101'], 'percent'];
        yield 'çok büyük artış' => [[...$base, 'kind' => 'spending', 'direction' => 'up', 'percent' => '501'], 'percent'];
        yield 'kural yok' => [[...$base, 'kind' => 'rule_stop'], 'recurring_rule_id'];
        yield 'süre sıfır' => [[...$base, 'kind' => 'monthly_out', 'amount' => '5', 'months' => '0'], 'months'];
        yield 'uzun açıklama' => [[...$base, 'kind' => 'once_out', 'amount' => '5', 'label' => str_repeat('a', 121)], 'label'];
    }

    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_are_rejected(array $data, string $field): void
    {
        $this->addChange($this->scenario(), $data)->assertSessionHasErrors($field);
        $this->assertSame(0, ScenarioChange::count());
    }

    public function test_rule_must_be_own_and_in_the_same_currency(): void
    {
        $other = Account::factory()->create(['user_id' => User::factory()->create()->id]);
        $foreign = $this->rule('Yabancı', 'income', '100', '2026-12-20', $other);
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $dollar = $this->rule('Dolar', 'income', '100', '2026-12-20', $usd);
        $s = $this->scenario();

        foreach ([$foreign, $dollar] as $rule) {
            $this->addChange($s, ['kind' => 'rule_stop', 'recurring_rule_id' => $rule->id, 'starts_on' => '2026-12-10'])->assertSessionHasErrors('recurring_rule_id');
        }
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertDontSee('Yabancı')->assertDontSee('Dolar ·');
    }

    public function test_change_can_be_edited_even_after_its_start_passed(): void
    {
        $s = $this->scenario();
        $c = $s->adjustments()->create(['kind' => ChangeKind::MonthlyOut, 'amount_minor' => 100000, 'starts_on' => '2026-12-01']);

        $this->actingAs($this->user)->get(route('scenarios.show', ['scenario' => $s->id, 'duzenle' => $c->id]))->assertOk()->assertSee('value="1000,00"', false);
        $this->send('PUT', route('scenarios.changes.update', [$s->id, $c->id]), ['kind' => 'once_out', 'amount' => '250', 'starts_on' => '2026-12-01', 'months' => '3'])->assertSessionHasNoErrors();
        $this->assertSame([ChangeKind::OnceOut, 25000, null], [$c->fresh()->kind, $c->fresh()->amount_minor, $c->fresh()->months]);

        $this->send('PUT', route('scenarios.changes.update', [$s->id, $c->id]), ['kind' => 'once_out', 'amount' => '250', 'starts_on' => '2026-11-30'])->assertSessionHasErrors('starts_on');
    }

    public function test_failed_form_keeps_the_input_even_when_kind_is_not_text(): void
    {
        $s = $this->scenario();
        $url = route('scenarios.show', $s->id);
        $this->actingAs($this->user)->from($url)->followingRedirects()->post(route('scenarios.changes.store', $s->id), [SubmitOnce::FIELD => Str::random(40), 'kind' => ['x'], 'starts_on' => '2026-12-20', 'label' => 'Kalsın'])
            ->assertOk()->assertSee('value="Kalsın"', false);
    }

    public function test_double_submit_adds_one_change(): void
    {
        $s = $this->scenario();
        $data = [SubmitOnce::FIELD => Str::random(40), 'kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20'];
        $this->addChange($s, $data);
        $this->addChange($s, $data);
        $this->assertSame(1, ScenarioChange::count());
    }

    // --- Sınırlar ---

    public function test_scenario_and_change_counts_are_limited(): void
    {
        $s = $this->scenario();
        $s->adjustments()->createMany(array_fill(0, Scenario::MAX_CHANGES, ['kind' => ChangeKind::OnceOut, 'amount_minor' => 1, 'starts_on' => '2026-12-20']));
        $this->addChange($s, ['kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20'])->assertSessionHasErrors('kind');
        $this->assertSame(Scenario::MAX_CHANGES, ScenarioChange::count());

        while (Scenario::count() < Scenario::MAX_PER_USER) {
            $this->scenario();
        }
        $this->send('POST', '/scenarios', ['template' => 'blank', 'currency' => 'TRY'])->assertSessionHasErrors('form');
        $this->send('POST', route('scenarios.copy', $s->id))->assertSessionHasErrors('form');
        $this->assertSame(Scenario::MAX_PER_USER, Scenario::count());
    }

    public function test_copy_rename_and_delete(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => ChangeKind::RulePercent, 'recurring_rule_id' => $this->salary->id, 'percent' => 10, 'months' => 4, 'starts_on' => '2026-12-20']);

        $this->send('POST', route('scenarios.copy', $s->id))->assertRedirect();
        $copy = Scenario::latest('id')->first();
        $this->assertSame('Deneme (kopya)', $copy->name);
        $fields = ['kind', 'recurring_rule_id', 'percent', 'months', 'starts_on'];
        $this->assertEquals($s->adjustments()->sole()->only($fields), $copy->adjustments()->sole()->only($fields));

        $this->send('PUT', route('scenarios.update', $s->id), ['name' => 'Yeni ad'])->assertRedirect();
        $this->assertSame('Yeni ad', $s->fresh()->name);
        $this->send('PUT', route('scenarios.update', $s->id), ['name' => ''])->assertSessionHasErrors('name', null, 'rename');

        $this->send('DELETE', route('scenarios.changes.destroy', [$s->id, $s->adjustments()->sole()->id]))->assertRedirect();
        $this->send('DELETE', route('scenarios.destroy', $copy->id))->assertRedirect(route('scenarios.index'));
        $this->assertSame([1, 0], [Scenario::count(), ScenarioChange::count()]);
    }

    // --- Yetki, gizlilik ve güvenlik ---

    public function test_other_users_scenarios_look_missing(): void
    {
        $other = User::factory()->create();
        $s = $this->scenario($other);
        $c = $s->adjustments()->create(['kind' => ChangeKind::OnceOut, 'amount_minor' => 100, 'starts_on' => '2026-12-20']);
        $mine = $this->scenario();
        $change = ['kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20'];

        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertNotFound();
        $this->send('PUT', route('scenarios.update', $s->id), ['name' => 'x'])->assertNotFound();
        $this->send('DELETE', route('scenarios.destroy', $s->id))->assertNotFound();
        $this->send('POST', route('scenarios.copy', $s->id))->assertNotFound();
        $this->addChange($s, $change)->assertNotFound();
        $this->send('PUT', route('scenarios.changes.update', [$s->id, $c->id]), $change)->assertNotFound();
        $this->send('DELETE', route('scenarios.changes.destroy', [$s->id, $c->id]))->assertNotFound();
        // Kendi senaryosunun adresiyle başkasının değişikliğine de ulaşılamaz.
        $this->send('PUT', route('scenarios.changes.update', [$mine->id, $c->id]), $change)->assertNotFound();
        $this->send('DELETE', route('scenarios.changes.destroy', [$mine->id, $c->id]))->assertNotFound();

        $this->assertSame([100, 'Deneme'], [$c->fresh()->amount_minor, $s->fresh()->name]);
    }

    public function test_guests_go_to_login(): void
    {
        $this->get('/scenarios')->assertRedirect(route('login'));
    }

    public function test_privacy_mode_hides_every_amount_and_the_chart(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => ChangeKind::OnceOut, 'amount_minor' => 1234500, 'starts_on' => '2026-12-20']);

        foreach (['/scenarios', route('scenarios.show', $s->id)] as $url) {
            $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get($url)->assertOk()->getContent();
            $main = Str::between($html, '<main', '</main>');
            $this->assertStringContainsString('₺•••', $main);
            $this->assertDoesNotMatchRegularExpression('/₺[\d.]/u', $main);
            $this->assertStringNotContainsString('<polyline', $main);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $s = $this->scenario();
        $s->update(['name' => '<script>alert(1)</script>']);
        $s->adjustments()->create(['kind' => ChangeKind::OnceOut, 'label' => '"><img src=x>', 'amount_minor' => 1, 'starts_on' => '2026-12-20']);

        foreach (['/scenarios', route('scenarios.show', $s->id)] as $url) {
            $this->actingAs($this->user)->get($url)->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x>', false);
        }
    }

    public function test_query_count_does_not_grow_with_scenarios_or_changes(): void
    {
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $s = $this->scenario();
        $fill = fn (Scenario $x) => $x->adjustments()->create(['kind' => ChangeKind::RuleStop, 'recurring_rule_id' => $this->salary->id, 'starts_on' => '2026-12-20']);
        $fill($s);
        $count('/scenarios');
        $before = [$count('/scenarios'), $count(route('scenarios.show', $s->id))];
        foreach (range(1, 8) as $_) {
            $fill($s);
            $fill($this->scenario());
        }
        $this->assertSame($before, [$count('/scenarios'), $count(route('scenarios.show', $s->id))]);
    }

    public function test_english_page(): void
    {
        $this->user->update(['locale' => 'en']);
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => ChangeKind::Spending, 'percent' => -10, 'starts_on' => '2026-12-20']);
        $this->actingAs($this->user)->get(route('scenarios.show', $s->id))->assertOk()->assertSee('down 10%')->assertDontSee('scenarios.');
    }

    // --- Grafik ---

    public function test_chart_shares_one_scale_and_lists_months(): void
    {
        $today = CarbonImmutable::parse('2026-12-31');
        $line = fn (int $from, int $step) => array_map(fn ($i) => ['date' => $today->addDays($i)->toDateString(), 'expected_minor' => $from + $i * $step], range(0, 90));
        $chart = ScenarioChart::build($line(1000000, 0), $line(1000000, -20000), $today, 3);

        foreach (explode(' ', $chart['plan'].' '.$chart['scenario']) as $pair) {
            [$x, $y] = array_map('intval', explode(',', $pair));
            $this->assertTrue($x >= 0 && $x <= ChartScale::SIZE && $y >= 0 && $y <= ChartScale::SIZE, $pair);
        }
        $this->assertSame(['2026-12-31', '2027-01-31', '2027-02-28', '2027-03-31'], array_column($chart['rows'], 'date'));
        $this->assertSame([1000000, -800000], [$chart['rows'][3]['plan'], $chart['rows'][3]['scenario']]);
        // Değer kutusu iki uçta da gerçek günü ve tutarı gösterir.
        $last = end($chart['stops']);
        $this->assertSame(['2027-03-31', ChartScale::SIZE, -800000], [$last['date'], $last['x'], $last['scenario']]);
    }
}
