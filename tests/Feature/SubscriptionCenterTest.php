<?php

namespace Tests\Feature;

use App\Actions\Recurring\CancelSubscription;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Planning\SubscriptionCenter;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Abonelik merkezi (ADR 0063): gelire oran, işaretler, iptal sonrası, denemeler ve fatura eşleştirme. */
class SubscriptionCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-07-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Eğlence']);
    }

    /** @param  array<string, mixed>  $extra */
    private function rule(string $name, string $amount, string $start, array $extra = []): RecurringRule
    {
        return RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => $amount,
            'description' => $name, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start, ...$extra]);
    }

    private function spend(string $description, string $amount, string $date, string $type = 'expense', ?Account $account = null): Transaction
    {
        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => ($account ?? $this->bank)->id, 'category_id' => $this->category->id, 'type' => $type, 'amount' => $amount, 'date' => $date, 'description' => $description]);
    }

    /** @return array<string, mixed> */
    private function center(): array
    {
        return app(SubscriptionCenter::class)->build($this->user->id, BusinessDate::today());
    }

    public function test_weekly_monthly_and_yearly_costs_share_one_equivalent_and_income_ratio(): void
    {
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $sport = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Spor']);
        $this->rule('Haftalık', '10', '2026-07-13', ['frequency' => 'weekly', 'category_id' => $sport->id]);
        $this->rule('Aylık', '100', '2026-07-15');
        $this->rule('Yıllık', '1200', '2026-12-01', ['frequency' => 'yearly']);
        $this->rule('Dolar', '5', '2026-07-20', ['account_id' => $dollar->id]);
        $this->assertNull($this->center()['totals']['TRY']['income_percent']);
        foreach (['2026-05-01', '2026-06-01'] as $day) {
            $this->spend('Maaş', '10000', $day, 'income');
        }
        $c = $this->center();
        // 520 + 1.200 + 1.200 = 2.920; yıllık gelir 120.000 → %2.
        $this->assertSame([292000, 24333, 3, 2], [$c['totals']['TRY']['yearly'], $c['totals']['TRY']['monthly'], $c['totals']['TRY']['count'], $c['totals']['TRY']['income_percent']]);
        $this->assertSame([['name' => 'Eğlence', 'yearly' => 240000, 'percent' => 82], ['name' => 'Spor', 'yearly' => 52000, 'percent' => 17]], $c['totals']['TRY']['categories']);
        $this->assertSame([6000, null], [$c['totals']['USD']['yearly'], $c['totals']['USD']['income_percent']]);
        $this->assertSame(['2026-07-13', '2026-07-15', '2026-07-20', '2026-07-20', '2026-07-27', '2026-08-03'], array_column($c['renewals'], 'date'));
    }

    public function test_marks_alternative_price_and_trial(): void
    {
        $rule = $this->rule('Müzik', '100', '2026-07-15');
        $this->actingAs($this->user)->put("/subscriptions/{$rule->id}/isaretler", ['usage' => 'unused', 'importance' => 'low', 'trial_ends_on' => '2026-07-14', 'alternative_amount' => '1.000,00', 'alternative_period' => 'yearly'])->assertSessionHasNoErrors();
        $this->assertSame([120000, 1], [$this->center()['totals']['TRY']['unused_yearly'], count($this->center()['trials'])]);
        $this->get('/subscriptions')->assertOk()->assertSee(__('subscriptions.detail.usages.unused'))->assertSee('₺200,00')->assertSee('14 Temmuz 2026');
        // Gizlilik modunda tutar alanı formda yoktur; gönderilmeyen fiyat silinmez.
        $this->put("/subscriptions/{$rule->id}/isaretler", ['usage' => 'often', 'importance' => '', 'trial_ends_on' => ''])->assertSessionHasNoErrors();
        $d = SubscriptionDetail::sole();
        $this->assertSame(['often', null, null, 100000, 'yearly'], [$d->usage, $d->importance, $d->trial_ends_on, $d->alternative_minor, $d->alternative_period]);
        $this->put("/subscriptions/{$rule->id}/isaretler", ['usage' => 'hep', 'alternative_amount' => '-5'])->assertSessionHasErrorsIn('abonelik-'.$rule->id, ['usage', 'alternative_amount', 'alternative_period']);
        $this->put("/subscriptions/{$rule->id}/isaretler", ['alternative_amount' => '', 'alternative_period' => 'yearly']);
        $this->assertNull(SubscriptionDetail::sole()->alternative_minor);
    }

    public function test_cancelled_subscription_keeps_expected_and_realised_savings_apart(): void
    {
        $rule = $this->rule('Netflix', '200', '2026-07-15');
        $other = $this->rule('Gazete', '50', '2026-07-15');
        app(CancelSubscription::class)->handle($rule);
        $this->assertSame([0, 240000], [$this->center()['cancelled'][0]['realised'], $this->center()['cancelled'][0]['yearly']]);
        $this->assertSame(60000, $this->center()['totals']['TRY']['yearly']);

        $this->travelTo('2026-09-20 10:00:00');
        $this->assertSame(60000, $this->center()['cancelled'][0]['realised']);
        // Başka işyeri, üç kattan pahalı tutar ve iptalden önceki ödeme eşleşmez.
        $this->spend('Migros', '200', '2026-08-15');
        $this->spend('NETFLIX TV', '1500', '2026-08-16');
        $this->spend('NETFLIX.COM', '200', '2026-07-09');
        $this->assertSame([], $this->center()['cancelled'][0]['charges']);
        $this->spend('NETFLIX.COM AMSTERDAM', '229', '2026-08-15');
        $c = $this->center()['cancelled'][0];
        $this->assertSame([['2026-08-15', 22900], 37100], [[$c['charges'][0]['date'], $c['charges'][0]['minor']], $c['realised']]);
        // Süren başka aboneliğin ödemesi iptal edilenin çekimi değildir.
        $family = $this->rule('Netflix Aile', '260', '2026-10-01');
        $this->spend('Netflix Aile', '260', '2026-09-01')->forceFill(['recurring_rule_id' => $family->id, 'recurring_occurrence_on' => '2026-09-01'])->save();
        $this->assertSame(37100, $this->center()['cancelled'][0]['realised']);
        // Yinelenen iptal isteği ilk günü değiştirmez.
        $day = $rule->fresh()->detail->cancelled_on->toDateString();
        app(CancelSubscription::class)->handle($rule->fresh());
        $this->assertSame([$day, 37100], [$rule->fresh()->detail->cancelled_on->toDateString(), $this->center()['cancelled'][0]['realised']]);
        $this->actingAs($this->user)->get('/subscriptions')->assertSee('15 Ağustos 2026')->assertSee('₺371,00');

        $this->post("/subscriptions/{$rule->id}/yeniden-baslat")->assertRedirect();
        $detail = $rule->fresh()->detail;
        $this->assertSame([null, '2026-09-20', false], [$detail->cancelled_on, $detail->restarted_on->toDateString(), $rule->fresh()->isPaused()]);
        $this->assertSame([], $this->center()['cancelled']);
        // Yalnızca durdurulan kural iptal sayılmaz.
        $other->forceFill(['paused_at' => now()])->save();
        $this->assertSame([], $this->center()['cancelled']);
    }

    public function test_waiting_bill_is_linked_to_a_manual_expense_only_after_confirmation(): void
    {
        $rule = $this->rule('Elektrik faturası', '300', '2026-07-08', ['amount_varies' => true]);
        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $rule->id, 'due_on' => '2026-07-08']);
        // Değişken gelir fatura değildir, eşleşme olarak önerilmez.
        $income = $this->rule('Acme danışmanlık', '900', '2026-07-08', ['type' => 'income', 'amount_varies' => true]);
        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $income->id, 'due_on' => '2026-07-08']);
        $this->spend('Acme danışmanlık', '900', '2026-07-08', 'income');
        $this->assertSame([], $this->center()['matches']);
        RecurringPending::where('recurring_rule_id', $income->id)->delete();
        $this->spend('Su faturası', '300', '2026-07-08');
        $this->spend('Enerjisa elektrik', '412', '2026-06-20');
        $this->assertSame([], $this->center()['matches']);
        $t = $this->spend('Enerjisa elektrik', '412', '2026-07-09');
        $this->assertSame([$t->id, '2026-07-08'], [$this->center()['matches'][0]['transaction']->id, $this->center()['matches'][0]['due_on']]);
        $this->assertNull($t->fresh()->recurring_rule_id);

        $far = $this->spend('Enerjisa elektrik', '90', '2026-06-01');
        $this->actingAs($this->user)->post("/subscriptions/{$rule->id}/eslestir", ['due_on' => '2026-07-08', 'transaction_id' => $far->id])->assertSessionHasErrors('form');
        $this->assertSame(1, RecurringPending::count());
        $this->get('/subscriptions')->assertSee('id="eslesmeler"', false);
        $before = Transaction::count();
        $this->post("/subscriptions/{$rule->id}/eslestir", ['due_on' => '2026-07-08', 'transaction_id' => $t->id])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame([$rule->id, '2026-07-08', 41200, '2026-07-09', $before, 0], [$t->recurring_rule_id, $t->recurring_occurrence_on->toDateString(), $t->amount->minor, $t->date->toDateString(), Transaction::count(), RecurringPending::count()]);
        // Aynı fatura ikinci kez kapatılamaz.
        $this->post("/subscriptions/{$rule->id}/eslestir", ['due_on' => '2026-07-08', 'transaction_id' => $far->id])->assertSessionHasErrors('form');
    }

    public function test_api_summary_actions_and_isolation(): void
    {
        $rule = $this->rule('Netflix', '200', '2026-07-15');
        $this->getJson('/api/v1/subscriptions/summary')->assertUnauthorized();
        $this->actingAs($this->user)->putJson("/api/v1/subscriptions/{$rule->id}/details", ['usage' => 'sometimes', 'alternative_amount' => '150', 'alternative_period' => 'monthly'])->assertOk()->assertJsonPath('data.usage', 'sometimes')->assertJsonPath('data.alternative_amount', '150.00');
        $this->getJson('/api/v1/subscriptions/summary')->assertOk()->assertJsonPath('data.totals.0.yearly', '2400.00')->assertJsonPath('data.alternatives.0.difference', '600.00')->assertJsonPath('data.renewals.0.date', '2026-07-15');
        $this->postJson("/api/v1/subscriptions/{$rule->id}/cancel")->assertOk()->assertJsonPath('data.cancelled_on', '2026-07-10')->assertJsonPath('data.paused', true);
        $this->getJson('/api/v1/subscriptions/summary')->assertJsonPath('data.cancelled.0.expected_yearly', '2400.00')->assertJsonPath('data.totals.0.count', 0);
        $this->postJson("/api/v1/subscriptions/{$rule->id}/restart")->assertOk()->assertJsonPath('data.cancelled_on', null);
        $this->postJson("/api/v1/subscriptions/{$rule->id}/link", ['due_on' => '2026-07-08', 'transaction_id' => 1])->assertConflict();
        $this->putJson("/api/v1/subscriptions/{$rule->id}/details", ['usage' => 'x'])->assertUnprocessable();

        $other = User::factory()->create();
        $this->actingAs($other)->putJson("/api/v1/subscriptions/{$rule->id}/details", ['usage' => 'often'])->assertNotFound();
        foreach (['cancel', 'restart'] as $action) {
            $this->postJson("/api/v1/subscriptions/{$rule->id}/{$action}")->assertNotFound();
        }
        $this->post("/subscriptions/{$rule->id}/iptal")->assertNotFound();
        $this->getJson('/api/v1/subscriptions/summary')->assertOk()->assertJsonCount(0, 'data.totals');
    }

    public function test_privacy_mode_hides_amounts_and_the_price_field(): void
    {
        $this->rule('Müzik', '123', '2026-07-15');
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/subscriptions')->assertOk()->assertDontSee('123')->assertDontSee('name="alternative_amount"', false)->assertSee('•••');
        $this->user->update(['locale' => 'en']);
        $this->withCookie('privacy', 'off')->get('/subscriptions')->assertOk()->assertSee('Renewing in the next 30 days')->assertSee('does not cancel anything');
    }
}
