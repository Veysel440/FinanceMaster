<?php

namespace Tests\Feature\Web;

use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Planning\RecurringSuggestions;
use App\Services\Planning\Subscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Abonelikler ve faturalar: yıllık yük, fiyat geçmişi, zam uyarısı, yıllık öneri (ADR 0055), iptal günü (ADR 0057). */
class SubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->now('2026-03-20');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function now(string $day): void
    {
        $this->travelTo($day.' 09:00:00');
        CarbonImmutable::setTestNow($day.' 09:00:00');
    }

    /** @param  array<string, mixed>  $extra */
    private function rule(string $name, string $amount, string $start, array $extra = [], ?User $as = null): RecurringRule
    {
        return app(SaveRecurringRule::class)->create(($as ?? $this->user)->id, [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => $amount,
            'description' => $name, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start, ...$extra,
        ])->refresh();
    }

    private function spend(string $description, string $amount, string $date): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => $description]);
    }

    public function test_costs_are_totalled_per_currency_without_paused_or_finished_rules(): void
    {
        $this->rule('Netflix', '199.99', '2026-04-01');
        $this->rule('Alan adı', '600.00', '2026-05-01', ['frequency' => 'yearly']);
        $this->rule('Temizlik', '100.00', '2026-03-23', ['frequency' => 'weekly', 'interval' => 2]);
        $this->rule('Maaş', '50000', '2026-04-01', ['type' => 'income']);
        $this->rule('Biten', '10', '2026-03-01', ['end_date' => '2026-03-02']);
        $paused = $this->rule('Spor', '900', '2026-04-01');
        app(SaveRecurringRule::class)->update($paused, ['paused' => true]);
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->rule('Cloud', '10.00', '2026-04-01', ['account_id' => $usd->id]);
        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id, 'currency' => 'TRY']);
        $this->rule('Başkasının', '10.00', '2026-04-01', ['account_id' => $theirs->id], $other);

        $response = $this->actingAs($this->user)->getJson('/api/v1/subscriptions')->assertOk();
        // 199,99 × 12 + 600 + 100 × 52 ÷ 2 = 5.599,88; aylık: 199,99 + 50 + 216,66.
        $this->assertSame([
            ['currency' => 'TRY', 'monthly' => '466.65', 'yearly' => '5599.88'],
            ['currency' => 'USD', 'monthly' => '10.00', 'yearly' => '120.00'],
        ], $response->json('meta.totals'));
        $this->assertSame(['Temizlik', 'Netflix', 'Alan adı', 'Cloud', 'Spor'], array_column(array_column($response->json('data'), 'rule'), 'description'));
        $this->actingAs($this->user)->get('/subscriptions')->assertOk()->assertSee('Netflix')->assertDontSee('Biten')->assertDontSee('id="zamlar"', false);
    }

    public function test_a_raised_price_is_shown_and_applied_with_one_click(): void
    {
        $rule = $this->rule('Netflix', '199.00', '2026-02-15');
        app(SettleOccurrence::class)->pay($this->user->id, $rule->id, '2026-04-15', '249.00', '2026-03-20');

        $this->actingAs($this->user)->getJson('/api/v1/subscriptions')->assertOk()
            ->assertJsonPath('data.0.raised', ['amount' => '249.00', 'date' => '2026-03-20', 'yearly_extra' => '600.00'])
            ->assertJsonPath('data.0.prices', [['date' => '2026-03-20', 'amount' => '249.00'], ['date' => '2026-02-15', 'amount' => '199.00']]);
        $this->actingAs($this->user)->get('/subscriptions')->assertOk()->assertSee('id="zamlar"', false)->assertSee('600,00');

        $this->actingAs(User::factory()->create())->post("/subscriptions/{$rule->id}/fiyat")->assertNotFound();
        $this->assertSame(19900, $rule->refresh()->amount->minor);
        $this->actingAs($this->user)->post("/subscriptions/{$rule->id}/fiyat")->assertRedirect(route('subscriptions.index'))->assertSessionHas('status');
        $this->assertSame(24900, $rule->refresh()->amount->minor);
        $this->flushSession();
        $this->actingAs($this->user)->post("/subscriptions/{$rule->id}/fiyat")->assertRedirect(route('subscriptions.index'))->assertSessionMissing('status');
        $this->assertNull(Subscriptions::of($this->user->id)['items'][0]['raised']);
    }

    public function test_an_edited_rule_a_bill_and_a_lower_price_raise_no_alert(): void
    {
        $edited = $this->rule('Paket', '300.00', '2026-03-15');
        $this->now('2026-03-21');
        app(SaveRecurringRule::class)->update($edited, ['amount' => '150.00']); // Daha ucuz pakete geçti.
        $bill = $this->rule('Elektrik', '100.00', '2026-03-15', ['amount_varies' => true]);
        app(SettleOccurrence::class)->pay($this->user->id, $bill->id, '2026-03-15', '100.00', '2026-03-15');
        app(SettleOccurrence::class)->pay($this->user->id, $bill->id, '2026-04-15', '900.00', '2026-03-21');
        $cheaper = $this->rule('Müzik', '90.00', '2026-04-01');
        app(SettleOccurrence::class)->pay($this->user->id, $cheaper->id, '2026-04-01', '60.00', '2026-03-21');

        $this->assertSame([null, null, null], array_column(Subscriptions::of($this->user->id)['items'], 'raised'));
    }

    public function test_the_cancel_date_is_saved_shown_and_closed_by_pausing(): void
    {
        $form = ['type' => 'expense', 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'amount' => '199,00', 'description' => 'Deneme dizi', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-04-01'];
        $this->actingAs($this->user)->post('/recurring', [...$form, '_once' => Str::random(40), 'cancel_by' => '2026-03-19'])->assertSessionHasErrors('cancel_by');
        $this->actingAs($this->user)->post('/recurring', [...$form, '_once' => Str::random(40), 'cancel_by' => '2026-03-30'])->assertSessionHasNoErrors();
        $rule = RecurringRule::firstOrFail();
        $this->assertSame('2026-03-30', $rule->cancel_by->toDateString());

        $this->actingAs($this->user)->get('/subscriptions')->assertOk()->assertSee('id="iptaller"', false)->assertSee('30 Mart 2026');
        $this->actingAs($this->user)->get('/recurring?duzenle='.$rule->id)->assertOk()->assertSee('value="2026-03-30"', false);
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-03')->assertOk()->assertJsonPath('data.events', [
            ['date' => '2026-03-30', 'kind' => 'cancel_by', 'title' => 'Deneme dizi', 'type' => null, 'amount' => '199.00', 'remaining' => null, 'currency' => 'TRY', 'ref_id' => $rule->id],
        ]);
        $this->actingAs($this->user)->get('/calendar?gun=2026-03-30')->assertOk()->assertSee(__('calendar.day.cancelBy'));
        $this->actingAs(User::factory()->create())->get('/subscriptions')->assertOk()->assertDontSee('Deneme dizi');

        $this->actingAs($this->user)->post("/recurring/{$rule->id}/durum", ['paused' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($rule->refresh()->isPaused());
        $this->actingAs($this->user)->get('/subscriptions')->assertOk()->assertDontSee('id="iptaller"', false);
    }

    public function test_a_past_cancel_date_is_hidden_and_cleared_by_the_form(): void
    {
        $rule = $this->rule('Netflix', '199.00', '2026-04-15', ['cancel_by' => '2026-03-25']);
        $this->now('2026-03-26');
        $this->actingAs($this->user)->get('/subscriptions')->assertOk()->assertDontSee('id="iptaller"', false);
        $this->actingAs($this->user)->get('/recurring?duzenle='.$rule->id)->assertOk()->assertDontSee('value="2026-03-25"', false);
        $this->actingAs($this->user)->put("/recurring/{$rule->id}", ['amount' => '199,00', 'cancel_by' => ''])->assertSessionHasNoErrors();
        $this->assertNull($rule->refresh()->cancel_by);
    }

    public function test_setting_only_the_cancel_date_keeps_the_price_alert(): void
    {
        $rule = $this->rule('Netflix', '199.00', '2026-02-15');
        app(SettleOccurrence::class)->pay($this->user->id, $rule->id, '2026-04-15', '249.00', '2026-03-20');
        $this->now('2026-03-21');
        $form = ['type' => 'expense', 'account_id' => (string) $this->bank->id, 'category_id' => (string) $this->category->id, 'amount' => '199,00', 'amount_varies' => '0', 'description' => 'Netflix', 'end_date' => ''];
        $this->actingAs($this->user)->put("/recurring/{$rule->id}", [...$form, 'cancel_by' => '2026-05-10'])->assertSessionHasNoErrors();

        $item = Subscriptions::of($this->user->id)['items'][0];
        $this->assertSame('2026-05-10', $item['rule']->cancel_by->toDateString());
        $this->assertSame(24900, $item['raised']['minor'] ?? null);
        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$rule->id}", ['cancel_by' => null])->assertOk()->assertJsonPath('data.cancel_by', null);
    }

    public function test_the_query_count_does_not_grow_with_the_rules(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Subscriptions::of($this->user->id);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->rule('Bir', '10', '2026-03-01');
        $one = $count();
        foreach (range(1, 6) as $i) {
            $this->rule("Kural {$i}", '10', '2026-03-01');
        }
        $this->assertSame($one, $count());
    }

    public function test_a_payment_repeated_after_a_year_is_suggested(): void
    {
        $this->spend('ALAN ADI YENILEME', '400.00', '2025-03-10');
        $this->spend('ALAN ADI YENILEME', '650.00', '2026-03-12');
        // Yıllık değil: arası kısa; seri bitmiş; dört kattan fazla farklı; bir yılda birden çok.
        foreach ([['Diş hekimi', '100', '2025-09-01'], ['Diş hekimi', '100', '2026-03-01'], ['Eski üyelik', '100', '2023-12-01'], ['Eski üyelik', '100', '2024-12-01'],
            ['Mobilya', '100', '2025-03-01'], ['Mobilya', '900', '2026-03-01'], ['Market', '50', '2025-03-01'], ['Market', '50', '2026-02-20'], ['Market', '50', '2026-03-01']] as $row) {
            $this->spend(...$row);
        }
        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.frequency', 'yearly')->assertJsonPath('data.0.amount', '650.00')->assertJsonPath('data.0.next_date', '2027-03-12');
        $this->actingAs($this->user)->get('/recurring')->assertOk()->assertSee(__('recurring.suggestions.every.yearly'));

        $key = app(RecurringSuggestions::class)->open($this->user->id)[0]['key'];
        $this->actingAs($this->user)->post("/recurring/oneri/{$key}/ekle")->assertSessionHasNoErrors();
        $rule = RecurringRule::firstOrFail();
        $this->assertSame(['yearly', '2027-03-12', 65000], [$rule->frequency, $rule->next_run_on->toDateString(), $rule->amount->minor]);
        $this->assertSame([], app(RecurringSuggestions::class)->open($this->user->id));
    }
}
