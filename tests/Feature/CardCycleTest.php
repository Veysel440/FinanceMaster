<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Cards\CardOverview;
use App\Services\Cards\CashLine;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ekstre ayarının geçmişi, 29–31 kesim günü ve tatil kaydırması (ADR 0073). */
class CardCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2026-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    /** @param  array<string, mixed>  $data */
    private function card(array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card', 'opening_balance' => '0', 'statement_day' => 15, 'payment_due_days' => 10, ...$data]);
    }

    private function spend(Account $card, int $minor, string $date): void
    {
        Transaction::forceCreate(['user_id' => $this->user->id, 'account_id' => $card->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount_minor' => $minor, 'currency' => 'TRY', 'date' => $date]);
    }

    /** @return array<string, mixed> */
    private function overview(): array
    {
        return app(CardOverview::class)->forUser($this->user->id)['cards'][0];
    }

    /** @return list<array{string, int, string, int}> */
    private function history(Account $card): array
    {
        return $card->cardCycles()->get()->map(fn ($c) => [$c->effective_from->toDateString(), $c->statement_day, $c->due_shift->value, $c->payment_due_days])->all();
    }

    /** Denetim raporundaki H5: kesim günü değişince 1.000 ₺'lik ekstre 0 ₺ oluyordu. */
    public function test_changing_the_statement_day_keeps_closed_statements(): void
    {
        $card = $this->card();
        $this->spend($card, 100000, '2026-03-10');
        $this->spend($card, 7000, '2026-03-16');
        $this->at('2026-03-18');
        $before = $this->overview()['last_statement'];
        $this->assertSame(['2026-03-15', '2026-03-25', 100000], [$before['closing_on'], $before['due_on'], $before['remaining_minor']]);

        $this->putJson("/api/v1/accounts/{$card->id}", ['statement_day' => 5, 'payment_due_days' => 20])->assertOk()->assertJsonPath('data.statement_day', 5);

        $after = $this->overview();
        $this->assertSame($before, $after['last_statement']);
        $this->assertSame(['2026-03-16', '2026-04-05', '2026-04-25', 7000], [$after['current_period']['start_on'], $after['current_period']['closing_on'], $after['current_period']['due_on'], $after['current_period']['spent_minor']]);
        $this->assertSame([['2026-01-10', 15, 'none', 10], ['2026-03-18', 5, 'none', 20]], $this->history($card));

        // Aynı gün düzeltme yeni satır açmaz; ilgisiz değişiklik geçmişe yazılmaz.
        $this->putJson("/api/v1/accounts/{$card->id}", ['statement_day' => 20])->assertOk();
        $this->at('2026-04-02');
        $this->putJson("/api/v1/accounts/{$card->id}", ['name' => 'Yeni ad', 'statement_day' => 20])->assertOk();
        $this->assertSame([['2026-01-10', 15, 'none', 10], ['2026-03-18', 20, 'none', 20]], $this->history($card));
        $this->assertSame('2026-03-20', $this->overview()['last_statement']['closing_on']);
    }

    /** Kısa dönemler yüzünden vadesi gelmemiş üç ekstre olabilir: hiçbiri gecikmiş sayılmaz, borç bir kez düşer. */
    public function test_three_unpaid_statements_are_not_overdue(): void
    {
        $card = $this->card(['statement_day' => 1, 'payment_due_days' => 31]);
        $this->spend($card, 1000, '2026-02-25');
        $this->at('2026-03-02');
        $card->update(['statement_day' => 5]);
        $this->spend($card, 200, '2026-03-04');
        $this->at('2026-03-06');
        $card->update(['statement_day' => 10]);
        $this->spend($card, 30, '2026-03-08');
        $this->spend($card, 4, '2026-03-12');
        $this->at('2026-03-12');

        $o = $this->overview();
        $this->assertSame([1234, 0, false, 1200, 30], [$o['debt_minor'], $o['overdue_minor'], $o['past_due'], $o['carried_over_minor'], $o['last_statement']['remaining_minor']]);
        $this->assertSame(['days_left' => 20, 'remaining_minor' => 1200], $o['previous_due']);
        $line = app(CashLine::class)->build($this->user->id, 'TRY', 90, BusinessDate::today());
        $this->assertSame([['2026-04-01', 1200], ['2026-04-10', 30], ['2026-05-11', 4]], array_map(fn ($p) => [$p['date'], $p['amount_minor']], $line['payments']));
        $due = app(CardOverview::class)->dueDates($this->user->id, BusinessDate::today(), CarbonImmutable::parse('2026-05-31'));
        $this->assertSame([['2026-04-01', 1000], ['2026-04-05', 200], ['2026-04-10', 30], ['2026-05-11', 4]], array_map(fn ($e) => [$e['date'], $e['remaining_minor']], $due));
    }

    public function test_the_due_date_moves_only_when_asked(): void
    {
        $fixed = $this->card(['statement_day' => 17]);
        $moved = $this->card(['name' => 'Kayan', 'statement_day' => 17, 'due_shift' => 'after']);
        $this->at('2026-05-20');

        // 27 Mayıs 2026 Kurban Bayramı'nın ilk günü; sonraki iş günü 1 Haziran.
        $cards = array_column(app(CardOverview::class)->forUser($this->user->id)['cards'], 'last_statement', 'account_id');
        $this->assertSame(['2026-05-27', '2026-06-01'], [$cards[$fixed->id]['due_on'], $cards[$moved->id]['due_on']]);
        $dates = array_column(app(CardOverview::class)->dueDates($this->user->id, CarbonImmutable::parse('2026-05-28'), CarbonImmutable::parse('2026-06-10')), 'account_id', 'date');
        $this->assertSame(['2026-06-01' => $moved->id], $dates);
    }

    public function test_day_31_installments_return_to_the_31st(): void
    {
        $card = $this->card(['statement_day' => 31]);
        $this->at('2026-02-10');
        $id = $this->postJson('/api/v1/installment-plans', ['account_id' => $card->id, 'category_id' => $this->category->id, 'amount' => '400', 'installment_count' => 4, 'purchase_date' => '2026-02-10'])->assertCreated()->json('data.id');

        $plan = InstallmentPlan::findOrFail($id);
        $this->assertSame(['2026-02-28', 31], [$plan->anchor_on->toDateString(), $plan->anchor_day]);
        $this->assertSame(['2026-03-31', '2026-04-30', '2026-05-31'], array_map(fn ($i) => $i['date']->toDateString(), $plan->pendingInstallments()));
        // Eski planda kesim günü yazılı değildir: gün anchor_on'unkidir.
        $plan->forceFill(['anchor_day' => null])->save();
        $this->assertSame('2026-03-28', $plan->refresh()->next_charge_on->toDateString());
    }

    public function test_the_api_and_the_form_accept_the_new_settings(): void
    {
        $id = $this->postJson('/api/v1/accounts', ['name' => 'Kart', 'type' => 'credit_card', 'statement_day' => 31, 'due_shift' => 'after'])
            ->assertCreated()->assertJsonPath('data.due_shift', 'after')->json('data.id');
        $this->putJson("/api/v1/accounts/{$id}", ['statement_day' => 32, 'due_shift' => 'before'])->assertUnprocessable()->assertJsonValidationErrors(['statement_day', 'due_shift']);
        $this->get("/accounts?duzenle={$id}")->assertOk()->assertSee('Son ödeme günü tatile gelirse');
        $card = Account::findOrFail($id);
        $this->assertSame([['2026-01-10', 31, 'after', 10]], $this->history($card));

        // Kart olmaktan çıkan hesapta kart ayarı ve geçmişi kalmaz.
        $this->putJson("/api/v1/accounts/{$id}", ['type' => 'bank'])->assertOk()->assertJsonPath('data.due_shift', 'none');
        $this->assertSame([], $this->history($card));
    }
}
