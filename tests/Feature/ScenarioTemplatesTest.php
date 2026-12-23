<?php

namespace Tests\Feature;

use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\Category;
use App\Models\EmergencyFundSetting;
use App\Models\Goal;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Planning\Scenarios\ChangeKind;
use App\Services\Planning\Scenarios\Scenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Senaryo şablonları ve hedef/fon etkisi (ADR 0064). */
class ScenarioTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private RecurringRule $salary;

    private RecurringRule $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->salary = $this->rule('Maaş', 'income', '5000', '2027-01-01');
        $this->rent = $this->rule('Ev kirası', 'expense', '3000', '2027-01-02');
        $this->rule('Aidat', 'expense', '3500', '2028-12-05');
    }

    private function rule(string $description, string $type, string $amount, string $start): RecurringRule
    {
        return RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id, 'name' => $description === 'Ev kirası' ? 'Kira' : 'Diğer'])->id,
            'type' => $type, 'amount' => $amount, 'description' => $description, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start]);
    }

    /** @return array{0: string, 1: int|null, 2: int|null, 3: int|null, 4: int|null}|null tür, tutar, yüzde, ay, kural */
    private function first(string $template, array $options = []): ?array
    {
        $id = $this->actingAs($this->user)->postJson('/api/v1/scenarios', ['template' => $template, 'currency' => 'TRY', ...$options])->assertCreated()->json('data.id');
        $c = Scenario::with('adjustments')->find($id)->adjustments->first();

        return $c === null ? null : [$c->kind->value, $c->amount_minor, $c->percent, $c->months, $c->recurring_rule_id];
    }

    public function test_templates_create_the_right_change_with_editable_values(): void
    {
        $this->assertSame(['rule_percent', null, -20, null, $this->salary->id], $this->first('salary_cut'));
        $this->assertSame(['rule_percent', null, 20, null, $this->salary->id], $this->first('raise'));
        $this->assertSame(['rule_percent', null, 35, null, $this->salary->id], $this->first('raise', ['percent' => 35]));
        $this->assertSame(['rule_stop', null, null, 5, $this->salary->id], $this->first('job_loss', ['months' => 5]));
        $this->assertSame(['rule_percent', null, 25, null, $this->rent->id], $this->first('rent_increase'));
        $this->assertSame(['spending', null, -10, null, null], $this->first('cut_spending'));
        $this->assertSame(['monthly_out', 19900, null, null, null], $this->first('new_subscription', ['amount' => '199']));
        $this->assertSame(['monthly_out', 250000, null, 36, null], $this->first('loan', ['amount' => '2500', 'months' => 36]));
        $this->assertSame(['once_out', 2000000, null, null, null], $this->first('purchase', ['amount' => '20000', 'months' => 5]));
        $this->assertSame(['rule_stop', null, null, null, $this->rent->id], $this->first('cancel_subscription', ['recurring_rule_id' => $this->rent->id]));
        $this->assertSame(['monthly_save', 50000, null, null, null], $this->first('save_more', ['amount' => '500']));
        $this->assertNull($this->first('emergency_fund'));
        EmergencyFundSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'monthly_minor' => 75000]);
        $this->assertSame(['monthly_save', 75000, null, null, null], $this->first('emergency_fund'));
        $this->assertNull($this->first('cancel_subscription'));
        // Hiçbir şablon gerçek kayda dokunmaz.
        $this->assertSame([0, 3, 500000], [Transaction::count(), RecurringRule::count(), $this->salary->fresh()->amount->minor]);
    }

    public function test_invalid_template_values_are_rejected(): void
    {
        $post = fn (array $data) => $this->actingAs($this->user)->postJson('/api/v1/scenarios', ['currency' => 'TRY', ...$data]);
        $post(['template' => 'salary_cut', 'percent' => 101])->assertJsonValidationErrors('percent');
        $post(['template' => 'purchase', 'amount' => '-1'])->assertJsonValidationErrors('amount');
        $post(['template' => 'cancel_subscription', 'recurring_rule_id' => $this->salary->id])->assertJsonValidationErrors('recurring_rule_id');
        $foreign = Account::factory()->create(['user_id' => User::factory()->create()->id]);
        $rule = RecurringRule::create(['user_id' => $foreign->user_id, 'account_id' => $foreign->id, 'category_id' => Category::factory()->create(['user_id' => $foreign->user_id])->id, 'type' => 'expense', 'amount' => '5', 'description' => 'x', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-01-02']);
        $post(['template' => 'cancel_subscription', 'recurring_rule_id' => $rule->id])->assertJsonValidationErrors('recurring_rule_id');
        $this->assertSame(0, Scenario::count());
    }

    public function test_saving_is_counted_for_goals_and_the_fund(): void
    {
        $goal = Goal::create(['user_id' => $this->user->id, 'title' => 'Tatil', 'target_amount' => '24000', 'end_date' => '2027-12-10']);
        EmergencyFundSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'expense_minor' => 300000]);
        Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings', 'opening_balance' => '6000']);
        $id = $this->actingAs($this->user)->postJson('/api/v1/scenarios', ['template' => 'save_more', 'amount' => '500', 'currency' => 'TRY'])->assertCreated()->json('data.id');
        $r = $this->getJson("/api/v1/scenarios/{$id}?months=12")->assertOk()->json('data.impact');
        // Planda ayda 2.000 kalır; ayrılan birikim harcama sayılmaz. İki uç gün dahil 13 birikim, ayda 500.
        $this->assertSame(['-500.00', '6500.00', '2000.00', '2000.00'], [$r['monthly_difference'], $r['saved'], $r['monthly_left_before'], $r['monthly_left_after']]);
        $this->assertSame(['before' => '6000.00', 'after' => '12500.00', 'months_before' => 2, 'months_after' => 4], $r['emergency_fund']);
        $this->assertSame([1, number_format(Goal::findOrFail($goal->id)->monthlyNeeded(now()->toImmutable())->minor / 100, 2, '.', '')], [$r['goals']['count'], $r['goals']['monthly_needed']]);

        // Gelir kesilince bakiye fonun altına iner: fon da azalır.
        $id = $this->postJson('/api/v1/scenarios', ['template' => 'job_loss', 'months' => 12, 'currency' => 'TRY'])->json('data.id');
        $r = $this->getJson("/api/v1/scenarios/{$id}?months=12")->json('data.impact');
        $this->assertSame(['0.00', 0, false], [$r['emergency_fund']['after'], $r['emergency_fund']['months_after'], $r['goals']['enough_after']]);
    }

    public function test_form_preselects_the_template_and_page_shows_the_impact(): void
    {
        $this->actingAs($this->user)->get('/scenarios?sablon=cancel_subscription&kural='.$this->rent->id)->assertOk()
            ->assertSee('<option value="cancel_subscription" data-fields="rule" selected', false)->assertSee('<option value="'.$this->rent->id.'" selected', false);
        $this->get('/scenarios?sablon[]=x')->assertOk();
        $this->post('/scenarios', [SubmitOnce::FIELD => Str::random(40), 'template' => 'save_more', 'amount' => '1.250,50', 'currency' => 'TRY'])->assertRedirect(route('scenarios.show', Scenario::sole()->id));
        $this->assertSame([ChangeKind::MonthlySave, 125050], [Scenario::sole()->adjustments->sole()->kind, Scenario::sole()->adjustments->sole()->amount_minor]);
        $this->get('/scenarios/'.Scenario::sole()->id)->assertOk()->assertSee(__('scenarios.impact.title'))->assertSee('₺1.250,50');
        $this->withCookie('privacy', 'on')->get('/scenarios/'.Scenario::sole()->id)->assertOk()->assertDontSee('1.250');
        foreach (Scenarios::TEMPLATES as $t) {
            foreach (['tr', 'en'] as $locale) {
                $this->assertNotSame("scenarios.template.{$t}.label", __("scenarios.template.{$t}.label", [], $locale));
            }
        }
    }
}
