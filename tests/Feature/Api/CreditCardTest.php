<?php

namespace Tests\Feature\Api;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Kredi kartı ayarları ve taksitli alışverişler (ADR 0018). Taksitlerin her
 * biri yalnızca bir kez ve doğru günde yazılmalı, toplamları kuruşu kuruşuna
 * alışveriş tutarı olmalı, kimse başkasının kartına ya da planına
 * erişememeli.
 */
class CreditCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $card;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');

        $this->user = User::factory()->create();
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '100000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $overrides */
    private function buy(array $overrides = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id,
            'category_id' => $this->category->id,
            'amount' => '1000.00',
            'installment_count' => 3,
            'purchase_date' => '2026-03-20',
            'description' => 'Telefon',
            ...$overrides,
        ]);
    }

    /** Zamanlayıcıyı o günün gece yarısından sonra çalışmış gibi çalıştırır. */
    private function runSchedulerOn(string $date): PendingCommand
    {
        $this->travelTo($date.' 00:15:00');
        CarbonImmutable::setTestNow($date.' 00:15:00');

        return $this->artisan('finance:post-installments');
    }

    /** @return list<array{string, string, int|null}> [tarih, tutar, taksit no] */
    private function postedInstallments(): array
    {
        return Transaction::whereNotNull('installment_plan_id')->orderBy('installment_number')->get()
            ->map(fn (Transaction $t) => [$t->date->format('Y-m-d'), $t->amount->toDecimal(), $t->installment_number])
            ->all();
    }

    // --- Kart ayarları ---

    public function test_card_settings_are_saved_and_returned(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/accounts', [
            'name' => 'Yeni kart', 'type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 12, 'credit_limit' => '25000.50',
        ])->assertCreated()
            ->assertJsonPath('data.statement_day', 5)
            ->assertJsonPath('data.payment_due_days', 12)
            ->assertJsonPath('data.credit_limit', '25000.50');
    }

    public function test_card_settings_are_ignored_on_other_account_types(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/accounts', [
            'name' => 'Vadesiz', 'type' => 'bank', 'statement_day' => 5, 'credit_limit' => '1000',
        ])->assertCreated()
            ->assertJsonPath('data.statement_day', null)
            ->assertJsonPath('data.credit_limit', null);
    }

    public function test_statement_day_is_a_day_of_the_month(): void
    {
        foreach ([0, 32] as $day) {
            $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->card->id}", ['statement_day' => $day])
                ->assertUnprocessable()->assertJsonValidationErrors('statement_day');
        }
        $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->card->id}", ['credit_limit' => '-5'])
            ->assertUnprocessable()->assertJsonValidationErrors('credit_limit');
    }

    public function test_card_with_active_installments_cannot_change_type(): void
    {
        $this->buy()->assertCreated();

        $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->card->id}", ['type' => 'bank'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->assertSame('credit_card', $this->card->fresh()->type);
    }

    public function test_account_that_stops_being_a_card_loses_card_settings(): void
    {
        $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->card->id}", ['type' => 'bank'])
            ->assertOk()
            ->assertJsonPath('data.statement_day', null)
            ->assertJsonPath('data.credit_limit', null);
    }

    // --- Taksitli alışveriş ---

    public function test_purchase_posts_the_first_installment_now_and_the_rest_later(): void
    {
        $this->buy()
            ->assertCreated()
            ->assertJsonPath('data.total', '1000.00')
            ->assertJsonPath('data.first_installment', '333.34')
            ->assertJsonPath('data.installment', '333.33')
            ->assertJsonPath('data.posted_count', 1)
            ->assertJsonPath('data.remaining', '666.66')
            // 20 Mart alışverişi 15 Nisan ekstresine girer; 2. taksit 15 Mayıs'ta.
            ->assertJsonPath('data.next_charge_on', '2026-05-15')
            ->assertJsonPath('data.status', 'active');

        $this->assertSame([['2026-03-20', '333.34', 1]], $this->postedInstallments());
        $tx = Transaction::whereNotNull('installment_plan_id')->sole();
        $this->assertSame('expense', $tx->type);
        $this->assertSame('Telefon (1/3)', $tx->description);
        $this->assertSame($this->card->id, $tx->account_id);
        $this->assertSame(1, AuditLog::where('action', 'installment_plan.created')->count());
    }

    public function test_scheduler_posts_each_installment_once_on_its_day(): void
    {
        $this->buy();

        $this->runSchedulerOn('2026-05-14')->expectsOutputToContain('0 taksit')->assertSuccessful();
        $this->runSchedulerOn('2026-05-15')->expectsOutputToContain('1 taksit')->assertSuccessful();
        $this->runSchedulerOn('2026-05-15')->expectsOutputToContain('0 taksit')->assertSuccessful();
        // Sunucu bir süre kapalı kaldıysa kaçan taksit yazılır.
        $this->runSchedulerOn('2026-09-01')->expectsOutputToContain('1 taksit')->assertSuccessful();

        $this->assertSame([
            ['2026-03-20', '333.34', 1],
            ['2026-05-15', '333.33', 2],
            ['2026-06-15', '333.33', 3],
        ], $this->postedInstallments());
        $plan = InstallmentPlan::sole();
        $this->assertSame('completed', $plan->status);
        $this->assertNull($plan->next_charge_on);
        $this->assertSame('0.00', $plan->remaining()->toDecimal());
        $this->assertSame(100000, (int) Transaction::whereNotNull('installment_plan_id')->sum('amount_minor'));
    }

    public function test_same_installment_can_never_be_written_twice(): void
    {
        $this->buy();
        $tx = Transaction::whereNotNull('installment_plan_id')->sole();

        $this->expectException(UniqueConstraintViolationException::class);
        Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1', 'date' => '2026-03-20',
            'installment_plan_id' => $tx->installment_plan_id, 'installment_number' => 1,
        ]);
    }

    public function test_old_purchase_skips_installments_already_recorded(): void
    {
        // Ocak'ta alınmış 6 taksitli alışveriş; ilk iki taksit zaten kaydedilmiş.
        $this->buy(['purchase_date' => '2026-01-10', 'amount' => '600', 'installment_count' => 6, 'already_charged' => 2])
            ->assertCreated()
            // 10 Ocak → 15 Ocak ekstresi; 3. taksit 15 Mart (bugünden önce, hemen yazılır).
            ->assertJsonPath('data.posted_count', 3)
            ->assertJsonPath('data.next_charge_on', '2026-04-15');

        $this->assertSame([['2026-03-15', '100.00', 3]], $this->postedInstallments());
    }

    public function test_card_without_statement_day_uses_monthly_anniversaries(): void
    {
        $this->card->update(['statement_day' => null]);

        $this->buy(['purchase_date' => '2026-01-31', 'installment_count' => 4, 'amount' => '400'])
            ->assertCreated()
            ->assertJsonPath('data.next_charge_on', '2026-03-31');

        $this->assertSame([['2026-01-31', '100.00', 1], ['2026-02-28', '100.00', 2]], $this->postedInstallments());
    }

    public function test_installments_need_an_active_credit_card(): void
    {
        $this->buy(['account_id' => $this->bank->id])->assertUnprocessable()->assertJsonValidationErrors('account_id');

        $this->card->update(['archived_at' => now()]);
        $this->buy()->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->assertSame(0, InstallmentPlan::count());
    }

    public function test_input_is_validated(): void
    {
        $cases = [
            ['installment_count' => 1],
            ['installment_count' => 37],
            ['amount' => '0'],
            ['amount' => '10.005'],
            ['purchase_date' => '2026-03-21'], // gelecekte
            ['purchase_date' => '2022-01-01'], // üç yıldan eski
            ['already_charged' => 3], // taksit sayısı kadar
            ['description' => str_repeat('a', 201)],
        ];
        foreach ($cases as $case) {
            $this->buy($case)->assertUnprocessable();
        }
        $this->buy(['amount' => '0.02', 'installment_count' => 3])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(0, InstallmentPlan::count());
    }

    public function test_cannot_use_someone_elses_card_or_category(): void
    {
        $mallory = User::factory()->create();
        $theirCategory = Category::factory()->create(['user_id' => $mallory->id]);

        $this->buy([], $mallory)->assertUnprocessable()->assertJsonValidationErrors(['account_id', 'category_id']);
        $this->buy(['category_id' => $theirCategory->id])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertSame(0, InstallmentPlan::count());
    }

    public function test_repeated_request_with_the_same_key_creates_one_plan(): void
    {
        $headers = ['Idempotency-Key' => 'taksit-1'];
        $first = $this->buy()->assertCreated(); // anahtarsız ilk istek
        $this->actingAs($this->user)->withHeaders($headers)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id, 'amount' => '500',
            'installment_count' => 2, 'purchase_date' => '2026-03-20',
        ])->assertCreated();
        $this->actingAs($this->user)->withHeaders($headers)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id, 'amount' => '500',
            'installment_count' => 2, 'purchase_date' => '2026-03-20',
        ])->assertCreated();

        $this->assertNotNull($first->json('data.id'));
        $this->assertSame(2, InstallmentPlan::count());
        $this->assertSame(2, Transaction::whereNotNull('installment_plan_id')->count());
    }

    // --- Erken kapama, iptal, silme ---

    public function test_early_payoff_posts_all_remaining_installments_today(): void
    {
        $id = $this->buy()->json('data.id');

        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.posted_count', 3)
            ->assertJsonPath('data.remaining', '0.00');

        $this->assertSame([
            ['2026-03-20', '333.34', 1],
            ['2026-03-20', '333.33', 2],
            ['2026-03-20', '333.33', 3],
        ], $this->postedInstallments());
        $this->assertSame(1, AuditLog::where('action', 'installment_plan.closed')->count());

        // Bitmiş plan yeniden kapatılamaz ya da iptal edilemez.
        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$id}/close")->assertUnprocessable();
        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$id}/cancel")->assertUnprocessable();
        $this->runSchedulerOn('2027-01-01')->expectsOutputToContain('0 taksit');
    }

    public function test_cancel_stops_future_installments_and_keeps_posted_ones(): void
    {
        $id = $this->buy()->json('data.id');

        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.next_charge_on', null)
            ->assertJsonPath('data.remaining', '0.00');

        $this->runSchedulerOn('2027-01-01')->expectsOutputToContain('0 taksit');
        $this->assertCount(1, $this->postedInstallments());
        $this->assertSame(1, AuditLog::where('action', 'installment_plan.cancelled')->count());
    }

    public function test_delete_removes_the_plan_and_its_installment_transactions(): void
    {
        $id = $this->buy(['purchase_date' => '2026-01-10'])->json('data.id');
        $other = Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '50', 'date' => '2026-03-01', 'description' => 'Kahve',
        ]);
        $this->assertGreaterThan(1, count($this->postedInstallments()));

        $this->actingAs($this->user)->deleteJson("/api/v1/installment-plans/{$id}")->assertOk();

        $this->assertSame(0, InstallmentPlan::count());
        $this->assertSame([], $this->postedInstallments());
        $this->assertNotNull($other->fresh(), 'Taksit olmayan işlemler silinmez.');
        $this->assertSame(1, AuditLog::where('action', 'installment_plan.deleted')->count());
    }

    public function test_archived_card_pauses_installments_until_restored(): void
    {
        $this->buy();
        $this->card->update(['archived_at' => now()]);

        $this->runSchedulerOn('2026-05-20')->expectsOutputToContain('0 taksit')->assertSuccessful();
        $this->assertCount(1, $this->postedInstallments());

        $this->card->update(['archived_at' => null]);
        $this->runSchedulerOn('2026-05-20')->expectsOutputToContain('1 taksit')->assertSuccessful();
        $this->assertCount(2, $this->postedInstallments());
    }

    public function test_plans_of_another_user_are_invisible(): void
    {
        $id = $this->buy()->json('data.id');
        $mallory = User::factory()->create();

        $this->actingAs($mallory)->getJson("/api/v1/installment-plans/{$id}")->assertNotFound();
        $this->actingAs($mallory)->postJson("/api/v1/installment-plans/{$id}/close")->assertNotFound();
        $this->actingAs($mallory)->postJson("/api/v1/installment-plans/{$id}/cancel")->assertNotFound();
        $this->actingAs($mallory)->deleteJson("/api/v1/installment-plans/{$id}")->assertNotFound();
        $this->actingAs($mallory)->getJson('/api/v1/installment-plans')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($mallory)->getJson('/api/v1/cards')->assertOk()->assertJsonCount(0, 'data.cards');

        $this->assertSame('active', InstallmentPlan::findOrFail($id)->status);
        $this->assertCount(1, $this->postedInstallments());
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/cards')->assertUnauthorized();
        $this->getJson('/api/v1/installment-plans')->assertUnauthorized();
        $this->postJson('/api/v1/installment-plans', [])->assertUnauthorized();
    }

    public function test_list_filters_by_card_and_status(): void
    {
        $first = $this->buy()->json('data.id');
        $this->buy(['description' => 'Kulaklık']);
        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$first}/cancel");

        $this->actingAs($this->user)->getJson('/api/v1/installment-plans?status=active')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Kulaklık');
        $this->actingAs($this->user)->getJson("/api/v1/installment-plans?account_id={$this->bank->id}")
            ->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/installment-plans?status=hepsi')->assertUnprocessable();
    }

    // --- Kart özeti, takvim, nakit akışı ---

    public function test_overview_shows_statement_debt_limit_and_upcoming_installments(): void
    {
        // Geçen dönem (16 Şubat – 15 Mart): 2.000 harcama, 300 iade.
        foreach ([['expense', '2000', '2026-03-01'], ['income', '300', '2026-03-10']] as [$type, $amount, $date]) {
            Transaction::create([
                'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
                'type' => $type, 'amount' => $amount, 'date' => $date,
            ]);
        }
        // Kesimden sonra 500 ödendi.
        Transfer::create([
            'user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $this->card->id,
            'amount' => Money::of('500', Currency::TRY), 'date' => '2026-03-18',
        ]);
        $this->buy(); // bugün 333,34; kalan 666,66

        $card = $this->actingAs($this->user)->getJson('/api/v1/cards')->assertOk()->json('data.cards.0');

        $this->assertSame($this->card->id, $card['account_id']);
        // Borç: 2000 − 300 − 500 + 333,34 = 1533,34
        $this->assertSame(153334, $card['debt_minor']);
        $this->assertSame(66666, $card['pending_installments_minor']);
        $this->assertSame(5000000, $card['limit_minor']);
        $this->assertSame(5000000 - 153334 - 66666, $card['available_minor']);
        $this->assertSame([
            'closing_on' => '2026-03-15', 'due_on' => '2026-03-25', 'days_left' => 5,
            'amount_minor' => 170000, 'paid_minor' => 50000, 'remaining_minor' => 120000,
        ], $card['last_statement']);
        $this->assertSame('2026-03-16', $card['current_period']['start_on']);
        $this->assertSame('2026-04-15', $card['current_period']['closing_on']);
        $this->assertSame(33334, $card['current_period']['spent_minor']);
        $this->assertSame([
            ['month' => '2026-05', 'amount_minor' => 33333],
            ['month' => '2026-06', 'amount_minor' => 33333],
        ], $card['schedule']);

        $this->actingAs($this->user)->getJson('/api/v1/cards')
            ->assertJsonPath('data.schedule.0', ['month' => '2026-05', 'currency' => 'TRY', 'amount_minor' => 33333]);
    }

    public function test_calendar_shows_installments_and_card_due_dates(): void
    {
        $this->buy();

        $events = collect($this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-05')->assertOk()->json('data.events'));

        $installment = $events->firstWhere('kind', 'installment');
        $this->assertSame('2026-05-15', $installment['date']);
        $this->assertSame('Telefon (2/3)', $installment['title']);
        $this->assertSame('333.33', $installment['amount']);

        // 15 Nisan ekstresinin son ödemesi 25 Nisan; Mayıs'ta 15 Mayıs ekstresi → 25 Mayıs.
        $due = $events->firstWhere('kind', 'card_due');
        $this->assertSame('2026-05-25', $due['date']);
        $this->assertSame($this->card->id, $due['ref_id']);
        $this->assertSame('333.33', $due['amount']);
    }

    public function test_forecast_includes_installments_and_does_not_double_count_them(): void
    {
        $this->buy(['purchase_date' => '2026-01-10', 'amount' => '3000']); // Ocak, Şubat ve Mart'ta taksit

        $forecast = $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=90')->assertOk()->json('data.0');

        $items = collect($forecast['items'])->where('source', 'installment')->values();
        $this->assertCount(0, $items, 'Üç taksitin hepsi zaten yazıldı.');
        // Geçmiş taksitler değişken harcama ortalamasına girmez (planlı kalemdir).
        $this->assertSame('0.00', $forecast['daily_variable']['expected']);

        $this->buy(['amount' => '900']);
        $items = collect($this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=90')->json('data.0.items'))
            ->where('source', 'installment')->values();
        $this->assertSame(['2026-05-15', '2026-06-15'], $items->pluck('date')->all());
        $this->assertNull($items[0]['rule_id']);
        $this->assertSame('300.00', $items[0]['amount']);
    }

    // --- Sağlamlaştırma ---

    public function test_scheduler_refuses_future_or_malformed_dates(): void
    {
        $this->buy();

        $this->artisan('finance:post-installments', ['--date' => '2026-03-21'])->assertExitCode(2);
        $this->artisan('finance:post-installments', ['--date' => '2026-02-30'])->assertExitCode(2);
        $this->artisan('finance:post-installments', ['--date' => '20.03.2026'])->assertExitCode(2);
        $this->artisan('finance:post-installments', ['--date' => '2026-03-20'])->expectsOutputToContain('0 taksit')->assertSuccessful();
        $this->assertCount(1, $this->postedInstallments());
    }

    public function test_action_rejects_someone_elses_category_even_without_the_request_layer(): void
    {
        $theirs = Category::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->expectException(ValidationException::class);
        try {
            app(SaveInstallmentPlan::class)->create($this->user->id, [
                'account_id' => $this->card->id, 'category_id' => $theirs->id, 'amount' => '300',
                'installment_count' => 3, 'purchase_date' => '2026-03-20',
            ]);
        } finally {
            $this->assertSame(0, InstallmentPlan::count());
        }
    }

    public function test_active_plans_are_limited_per_user(): void
    {
        $rows = array_map(fn (int $i) => [
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'description' => "p{$i}", 'total_minor' => 30000, 'currency' => 'TRY', 'installment_count' => 3,
            'purchase_date' => '2026-03-01', 'posted_count' => 1, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ], range(1, InstallmentPlan::MAX_ACTIVE_PER_USER));
        InstallmentPlan::insert($rows);

        $this->buy()->assertUnprocessable()->assertJsonValidationErrors('account_id');

        InstallmentPlan::whereKey(InstallmentPlan::value('id'))->update(['status' => 'completed']);
        $this->buy()->assertCreated();
    }

    public function test_scheduler_skips_a_plan_whose_card_no_longer_belongs_to_its_owner(): void
    {
        $this->buy();
        $this->card->forceFill(['user_id' => User::factory()->create()->id])->save();

        $this->runSchedulerOn('2026-05-15')->expectsOutputToContain('0 taksit')->assertSuccessful();
        $this->assertCount(1, $this->postedInstallments());
    }

    public function test_description_rejects_control_characters(): void
    {
        $this->buy(['description' => "Telefon\nİkinci satır"])->assertUnprocessable()->assertJsonValidationErrors('description');
    }

    /** Nisan ekstresi ödenince takvim kalanı sıfır gösterir; ödenmeyen ekstre sonraki dönemde devreden borçtur. */
    public function test_unpaid_and_carried_statement_amounts_are_returned(): void
    {
        $this->buy(['installment_count' => 2]);
        $this->runSchedulerOn('2026-04-16');
        $due = fn () => collect($this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-04')->assertOk()->json('data.events'))->firstWhere('kind', 'card_due');
        $card = fn () => $this->actingAs($this->user)->getJson('/api/v1/cards')->assertOk()->json('data.cards.0');
        $this->assertSame([$due()['amount'], '0.00', false], [$due()['remaining'], number_format($card()['carried_over_minor'] / 100, 2, '.', ''), $card()['past_due']]);

        $this->runSchedulerOn('2026-05-16');
        $this->assertGreaterThan(0, $card()['carried_over_minor']);
        $this->assertTrue($card()['past_due']);
    }
}
