<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Senaryo uçları (ADR 0035): karşılaştırma, şablonlar, değişiklikler ve yetki. */
class ScenarioApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/scenarios';

    private User $user;

    private Account $bank;

    private RecurringRule $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->salary = $this->rule('income', '5000', '2027-01-01');
        $this->rule('expense', '3000', '2027-01-02');
    }

    private function rule(string $type, string $amount, string $start, ?Account $account = null): RecurringRule
    {
        $account ??= $this->bank;

        return RecurringRule::create([
            'user_id' => $account->user_id, 'account_id' => $account->id, 'category_id' => Category::factory()->create(['user_id' => $account->user_id])->id,
            'type' => $type, 'amount' => $amount, 'description' => $type, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start,
        ]);
    }

    private function scenario(?User $user = null, string $currency = 'TRY'): Scenario
    {
        return Scenario::create(['user_id' => ($user ?? $this->user)->id, 'name' => 'Deneme', 'currency' => $currency]);
    }

    /** @param  array<string, mixed>  $data */
    private function change(Scenario $s, array $data): TestResponse
    {
        return $this->actingAs($this->user)->postJson(self::URL."/{$s->id}/changes", $data);
    }

    /** @return list<array{string, string, array<string, mixed>}> Senaryoya bağlı bütün uçlar. */
    private function endpoints(Scenario $s, ScenarioChange $c): array
    {
        $url = self::URL.'/'.$s->id;
        $change = ['kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20'];

        return [
            ['GET', $url, []],
            ['PUT', $url, ['name' => 'Ele geçti']],
            ['POST', $url.'/copy', []],
            ['POST', $url.'/changes', $change],
            ['PUT', $url.'/changes/'.$c->id, $change],
            ['DELETE', $url.'/changes/'.$c->id, []],
            ['DELETE', $url, []],
        ];
    }

    public function test_guest_gets_401(): void
    {
        $s = $this->scenario();
        $c = $s->adjustments()->create(['kind' => 'once_out', 'amount_minor' => 100, 'starts_on' => '2026-12-20']);
        foreach ([['GET', self::URL, []], ['POST', self::URL, ['template' => 'blank', 'currency' => 'TRY']], ...$this->endpoints($s, $c)] as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
        $this->assertSame([1, 1], [Scenario::count(), ScenarioChange::count()]);
    }

    public function test_list_compares_each_scenario_with_the_plan(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => 'once_out', 'amount_minor' => 2000000, 'starts_on' => '2026-12-15']);
        $this->scenario(User::factory()->create());

        // Plan: 10.000 + 12 × (5.000 − 3.000).
        $r = $this->actingAs($this->user)->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.months', 12)->json('data.0');
        $this->assertSame(['TRY', '34000.00', 'ok', '14000.00', 'short', '-20000.00'], [$r['currency'], $r['plan']['end_balance'], $r['plan']['verdict'], $r['result']['end_balance'], $r['result']['verdict'], $r['difference']]);
        $this->assertSame([['date' => '2026-12-15', 'balance' => '-10000.00'], '2026-12-15', true], [$r['result']['lowest'], $r['result']['first_negative_on'], $r['has_account']]);
        $this->assertArrayNotHasKey('points', $r['plan']);
        $this->getJson(self::URL.'?months=1')->assertJsonPath('data.0.plan.end_balance', '12000.00');
    }

    public function test_detail_has_daily_points_and_answers_when_and_how_much(): void
    {
        $s = $this->scenario();
        $this->change($s, ['kind' => 'once_out', 'label' => 'Araba peşinatı', 'amount' => '15000.00', 'starts_on' => '2026-12-20'])
            ->assertCreated()->assertJsonPath('data.changes.0.label', 'Araba peşinatı')->assertJsonPath('data.difference', '-15000.00');

        $r = $this->getJson(self::URL.'/'.$s->id)->assertOk()->json('data');
        $c = $r['changes'][0];
        $this->assertSame(
            ['once_out', '15000.00', null, null, '2026-12-20', null, '-15000.00', '10000.00', '2027-03-01'],
            [$c['kind'], $c['amount'], $c['direction'], $c['percent'], $c['starts_on'], $c['months'], $c['effect'], $c['max_amount'], $c['earliest_on']],
        );
        $this->assertSame([366, 366], [count($r['plan']['points']), count($r['result']['points'])]);
        $this->assertSame(['date' => '2026-12-20', 'expected' => '-5000.00', 'low' => '-5000.00', 'high' => '-5000.00'], $r['result']['points'][10]);
        $this->assertSame('10000.00', $r['plan']['points'][10]['expected']);

        $this->getJson(self::URL.'/'.$s->id.'?months=24')->assertJsonCount(732, 'data.plan.points')->assertJsonPath('meta.months', 24);
        $this->getJson(self::URL.'/'.$s->id.'?months=25')->assertUnprocessable()->assertJsonValidationErrors('months');
    }

    public function test_effects_add_up_to_the_difference_and_nothing_real_is_written(): void
    {
        $s = $this->scenario();
        $before = [Transaction::count(), RecurringRule::all()->toArray(), $this->bank->fresh()->toArray()];
        $this->change($s, ['kind' => 'rule_percent', 'recurring_rule_id' => $this->salary->id, 'direction' => 'up', 'percent' => 10, 'starts_on' => '2026-12-10'])->assertCreated();
        $r = $this->change($s, ['kind' => 'monthly_out', 'amount' => '250.25', 'starts_on' => '2027-01-05', 'months' => 2])->assertCreated()->json('data');

        // 12 maaşta 500'er zam, iki ay 250,25 gider.
        $this->assertSame(['6000.00', '-500.50'], array_column($r['changes'], 'effect'));
        $this->assertSame('5499.50', $r['difference']);
        $this->assertSame($before, [Transaction::count(), RecurringRule::all()->toArray(), $this->bank->fresh()->toArray()]);
    }

    public function test_template_creates_the_first_change(): void
    {
        $this->actingAs($this->user)->postJson(self::URL, ['template' => 'job_loss', 'currency' => 'TRY'])->assertCreated()
            ->assertJsonPath('data.name', 'İşten ayrılırsam')
            ->assertJsonPath('data.changes.0.kind', 'rule_stop')
            ->assertJsonPath('data.changes.0.recurring_rule_id', $this->salary->id)
            ->assertJsonPath('data.changes.0.months', 3)
            ->assertJsonPath('data.difference', '-15000.00');
        $this->assertSame($this->user->id, Scenario::sole()->user_id);
    }

    public function test_scenario_uses_only_its_own_currency(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '500']);
        $id = $this->actingAs($this->user)->postJson(self::URL, ['template' => 'blank', 'name' => 'Dolar', 'currency' => 'USD'])->assertCreated()->json('data.id');
        $this->change(Scenario::find($id), ['kind' => 'once_out', 'amount' => '100', 'starts_on' => '2026-12-20'])->assertCreated()
            ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.plan.end_balance', '500.00')->assertJsonPath('data.result.end_balance', '400.00');
        // Başka birimdeki düzenli işlem bu senaryoda kullanılamaz.
        $this->change(Scenario::find($id), ['kind' => 'rule_stop', 'recurring_rule_id' => $this->salary->id, 'starts_on' => '2026-12-20'])
            ->assertUnprocessable()->assertJsonValidationErrors('recurring_rule_id');
    }

    public function test_scenario_without_an_open_account_is_still_readable(): void
    {
        $s = $this->scenario(currency: 'EUR');
        $this->actingAs($this->user)->getJson(self::URL.'/'.$s->id)->assertOk()
            ->assertJsonPath('data.has_account', false)->assertJsonPath('data.plan', null)->assertJsonPath('data.result', null)->assertJsonPath('data.difference', null);
    }

    public function test_repeated_writes_with_the_same_key_add_one_record(): void
    {
        $s = $this->scenario();
        foreach ([
            [self::URL, ['template' => 'blank', 'currency' => 'TRY']],
            [self::URL."/{$s->id}/copy", []],
            [self::URL."/{$s->id}/changes", ['kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20']],
        ] as $i => [$url, $data]) {
            $send = fn () => $this->actingAs($this->user)->withHeader('Idempotency-Key', 'sen-'.$i)->postJson($url, $data)->assertCreated();
            $first = $send();
            $this->assertSame($first->json('data'), $send()->assertHeader('Idempotent-Replayed', 'true')->json('data'));
        }
        $this->assertSame([3, 1], [Scenario::count(), ScenarioChange::count()]);
    }

    public function test_change_is_rewritten_and_removed(): void
    {
        $s = $this->scenario();
        $id = $this->change($s, ['kind' => 'monthly_in', 'amount' => '100', 'months' => 3, 'starts_on' => '2026-12-20'])->json('data.changes.0.id');
        $url = self::URL."/{$s->id}/changes/{$id}";
        $this->putJson($url, ['kind' => 'spending', 'direction' => 'down', 'percent' => 20, 'amount' => 'yok sayılır', 'starts_on' => '2026-12-11'])->assertOk()
            ->assertJsonPath('data.changes.0.kind', 'spending')->assertJsonPath('data.changes.0.direction', 'down')->assertJsonPath('data.changes.0.percent', 20)
            ->assertJsonPath('data.changes.0.amount', null)->assertJsonPath('data.changes.0.months', null);
        $this->assertSame(-20, ScenarioChange::sole()->percent);
        $this->deleteJson($url)->assertOk()->assertJsonPath('data.changes', []);
        $this->deleteJson($url)->assertNotFound();
    }

    public function test_rename_copy_and_delete(): void
    {
        $s = $this->scenario();
        $s->adjustments()->create(['kind' => 'once_out', 'amount_minor' => 100, 'starts_on' => '2026-12-20']);
        $url = self::URL.'/'.$s->id;
        $this->actingAs($this->user)->putJson($url, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson($url, ['name' => 'Yeni ad', 'currency' => 'USD'])->assertOk()->assertJsonPath('data.name', 'Yeni ad')->assertJsonPath('data.currency', 'TRY');
        $this->postJson($url.'/copy')->assertCreated()->assertJsonPath('data.changes.0.amount', '1.00');
        $this->deleteJson($url)->assertOk();
        $this->getJson($url)->assertNotFound();
        $this->assertSame([1, 1], [Scenario::count(), ScenarioChange::count()]);
    }

    public function test_template_and_currency_are_validated(): void
    {
        $this->actingAs($this->user)->postJson(self::URL, ['template' => 'kotu', 'currency' => 'USD'])
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors(['template', 'currency']);
        // Veritabanı karşılaştırması harf büyüklüğüne bakmaz: "try" kaydedilirse her okuma 500 verirdi.
        $this->postJson(self::URL, ['template' => 'blank', 'currency' => 'try'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->assertSame(0, Scenario::count());
    }

    public function test_limits_are_enforced(): void
    {
        $s = $this->scenario();
        DB::table('scenario_changes')->insert(array_fill(0, Scenario::MAX_CHANGES, ['scenario_id' => $s->id, 'kind' => 'once_out', 'amount_minor' => 1, 'starts_on' => '2026-12-20']));
        $this->change($s, ['kind' => 'once_out', 'amount' => '5', 'starts_on' => '2026-12-20'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        DB::table('scenarios')->insert(array_fill(0, Scenario::MAX_PER_USER - 1, ['user_id' => $this->user->id, 'name' => 'x', 'currency' => 'TRY']));
        $this->postJson(self::URL, ['template' => 'blank', 'currency' => 'TRY'])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame(Scenario::MAX_PER_USER, Scenario::count());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidChanges(): iterable
    {
        $base = ['starts_on' => '2026-12-20'];
        yield 'bilinmeyen tür' => [[...$base, 'kind' => 'hack'], 'kind'];
        yield 'dizi tür' => [[...$base, 'kind' => ['once_out']], 'kind'];
        yield 'tutar yok' => [[...$base, 'kind' => 'once_out'], 'amount'];
        yield 'yerel yazım' => [[...$base, 'kind' => 'once_out', 'amount' => '1.500,00'], 'amount'];
        yield 'eksi tutar' => [[...$base, 'kind' => 'monthly_in', 'amount' => '-5'], 'amount'];
        yield 'geçmiş tarih' => [['starts_on' => '2026-12-09', 'kind' => 'once_out', 'amount' => '5'], 'starts_on'];
        yield 'yön yok' => [[...$base, 'kind' => 'spending', 'percent' => 5], 'direction'];
        yield 'yüzde fazla' => [[...$base, 'kind' => 'spending', 'direction' => 'down', 'percent' => 101], 'percent'];
        yield 'kural yok' => [[...$base, 'kind' => 'rule_stop'], 'recurring_rule_id'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_are_rejected(array $data, string $field): void
    {
        $this->change($this->scenario(), $data)->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame(0, ScenarioChange::count());
    }

    public function test_other_users_scenarios_look_missing(): void
    {
        $other = User::factory()->create();
        $theirs = $this->scenario($other);
        $change = $theirs->adjustments()->create(['kind' => 'once_out', 'amount_minor' => 100, 'starts_on' => '2026-12-20']);
        $mine = $this->scenario();
        $this->actingAs($this->user);
        foreach ($this->endpoints($theirs, $change) as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        // Kendi senaryosunun adresi üzerinden de başkasının değişikliğine ulaşılamaz.
        $this->deleteJson(self::URL."/{$mine->id}/changes/{$change->id}")->assertNotFound();
        $this->assertSame(['Deneme', 1, 2], [$theirs->fresh()->name, $theirs->adjustments()->count(), Scenario::count()]);

        $account = Account::factory()->create(['user_id' => $other->id]);
        $rule = $this->rule('income', '1', '2027-01-01', $account);
        $this->change($mine, ['kind' => 'rule_stop', 'recurring_rule_id' => $rule->id, 'starts_on' => '2026-12-20'])->assertUnprocessable()->assertJsonValidationErrors('recurring_rule_id');
    }

    /** Belge, yalnızca bazı türlerde gereken alanları her türde zorunlu göstermesin. */
    public function test_openapi_lists_only_the_always_required_change_fields(): void
    {
        $schemas = json_decode((string) file_get_contents(base_path('docs/openapi.json')), true)['components']['schemas'];
        $change = $schemas['SaveScenarioChangeRequest'];
        $this->assertSame([], array_intersect(['amount', 'direction', 'percent', 'recurring_rule_id'], $change['required'] ?? []));
        $this->assertContains('kind', $change['required']);

        $this->change($this->scenario(), ['kind' => 'once_out', 'starts_on' => '2026-12-20'])->assertUnprocessable()
            ->assertJsonValidationErrors(['amount' => __('validation.required', ['attribute' => __('validation.attributes.amount')])]);
    }
}
