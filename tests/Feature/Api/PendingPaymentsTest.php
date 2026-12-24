<?php

namespace Tests\Feature\Api;

use App\Actions\Recurring\GenerateRecurringTransactions;
use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\ImportDraft;
use App\Services\Import\ImportPreview;
use App\Services\Planning\CashflowForecast;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tutarı değişen fatura gerçek tutarını bekler; ekstre ve SMS onu ya da sıradaki tekrarı kapatır (ADR 0054). */
class PendingPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $bills;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->now('2026-03-20');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'currency' => 'TRY', 'opening_balance' => '0',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234']);
        $this->bills = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Faturalar']);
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
    private function rule(string $on, bool $varies = true, string $name = 'Enerjisa elektrik', string $amount = '400.00', array $extra = []): RecurringRule
    {
        return app(SaveRecurringRule::class)->create($this->user->id, [
            'account_id' => $this->bank->id, 'category_id' => $this->bills->id, 'type' => 'expense', 'amount' => $amount, 'amount_varies' => $varies,
            'description' => $name, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $on, ...$extra,
        ]);
    }

    private function pay(RecurringRule $rule, string $day, string $amount, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->postJson("/api/v1/recurring-rules/{$rule->id}/occurrences/{$day}/pay", ['amount' => $amount]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $lines
     * @return list<array<string, mixed>>
     */
    private function preview(array $lines): array
    {
        return app(ImportPreview::class)->annotate($this->bank->refresh(), array_map(fn (array $l, int $i) => [
            'line' => $i + 1, 'date' => $l[0], 'description' => $l[1], 'type' => 'expense', 'amount' => $l[2], 'error' => null,
        ], $lines, array_keys($lines)));
    }

    /** @return list<string> "kural günü" ya da "—"; soru işareti: belirsiz. */
    private function expected(array $lines): array
    {
        return array_map(fn (array $r) => ($r['expected']['date'] ?? '—').($r['uncertain'] ? '?' : ''), $this->preview($lines));
    }

    /** @param  array<string, mixed>  $row */
    private function import(array $row): TestResponse
    {
        return $this->actingAs($this->user)->withHeader('Idempotency-Key', 'bekleyen-'.(++$this->keys))->postJson('/api/v1/imports', [
            'account_id' => $this->bank->id, 'rows' => [['type' => 'expense', 'category_id' => $this->bills->id, ...$row]],
        ]);
    }

    /** @return list<string> */
    private function waiting(): array
    {
        return RecurringPending::orderBy('due_on')->get()->map(fn (RecurringPending $p) => $p->due_on->toDateString())->all();
    }

    // --- Fatura ---

    public function test_a_bill_waits_for_its_amount_instead_of_writing_the_estimate(): void
    {
        $rule = $this->rule('2026-02-15');
        $this->assertSame(['2026-02-15', '2026-03-15'], $this->waiting());
        $this->assertSame(0, Transaction::count());
        $this->assertSame('2026-04-15', $rule->refresh()->next_run_on->toDateString());
        app(GenerateRecurringTransactions::class)->handle($rule);
        $this->assertCount(2, $this->waiting());

        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/pending')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.due_on', '2026-02-15')->assertJsonPath('data.0.rule.amount_varies', true)->assertJsonPath('data.0.rule.amount', '400.00');

        $this->pay($rule, '2026-02-15', '300.00')->assertCreated()->assertJsonPath('data.amount', '300.00');
        $this->assertSame(['2026-03-15'], $this->waiting());
        $transaction = Transaction::firstOrFail();
        $this->assertSame([$rule->id, '2026-02-15', '2026-02-15', 'recurring'], [$transaction->recurring_rule_id, $transaction->recurring_occurrence_on->toDateString(), $transaction->date->toDateString(), $transaction->source]);

        // Aynı tekrar ikinci kez yazılamaz.
        $this->pay($rule, '2026-02-15', '300.00')->assertConflict()->assertJsonPath('code', 'occurrence_settled');
        $this->assertSame(1, Transaction::count());
    }

    public function test_the_estimate_rounds_half_a_minor_unit_up(): void
    {
        $rule = $this->rule('2026-02-15');
        $this->pay($rule, '2026-02-15', '100.00')->assertCreated();
        $this->pay($rule, '2026-03-15', '100.01')->assertCreated();
        $this->assertSame(10001, $rule->refresh()->amount->minor);
    }

    public function test_the_estimate_follows_the_last_three_payments(): void
    {
        $rule = $this->rule('2025-12-15');
        foreach (['2025-12-15' => '1000.00', '2026-01-15' => '100.00', '2026-02-15' => '200.00', '2026-03-15' => '300.01'] as $day => $amount) {
            $this->pay($rule, $day, $amount)->assertCreated();
        }
        $this->assertSame(20000, $rule->refresh()->amount->minor);
        // Günü gelmeden ödenen fatura sıradaki tekrarı kapatır.
        $this->pay($rule, '2026-04-15', '400.00')->assertCreated();
        $this->assertSame('2026-05-15', $rule->refresh()->next_run_on->toDateString());
        $this->pay($rule, '2026-07-15', '400.00')->assertConflict();
    }

    public function test_skipping_closes_the_bill_without_a_transaction(): void
    {
        $rule = $this->rule('2026-03-15');
        $skip = fn (?User $as = null) => $this->actingAs($as ?? $this->user)->postJson("/api/v1/recurring-rules/{$rule->id}/occurrences/2026-03-15/skip");
        $other = User::factory()->create();
        $skip($other)->assertNotFound();
        $this->pay($rule, '2026-03-15', '10.00', $other)->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/recurring-rules/pending')->assertOk()->assertJsonCount(0, 'data');
        $this->pay($rule, '2026-02-31', '10.00')->assertNotFound();
        $this->pay($rule, '2026-03-15', '-1')->assertUnprocessable();
        $this->assertSame(['2026-03-15'], $this->waiting());

        $skip()->assertOk();
        $skip()->assertConflict();
        $this->assertSame([[], 0], [$this->waiting(), Transaction::count()]);
    }

    public function test_the_forecast_keeps_an_unpaid_bill(): void
    {
        $this->rule('2026-03-15');
        $items = app(CashflowForecast::class)->forecast($this->user->id, 30)[0]['items'];
        $this->assertSame([['2026-03-20', 40000], ['2026-04-15', 40000]], array_map(fn (array $i) => [$i['date'], $i['amount_minor']], $items));
        $this->assertStringContainsString(__('recurring.estimated', ['name' => 'Enerjisa elektrik']), $items[0]['title']);
    }

    public function test_an_archived_account_keeps_the_bill_but_refuses_the_payment(): void
    {
        $rule = $this->rule('2026-03-15');
        $this->bank->update(['archived_at' => now()]);
        $this->pay($rule, '2026-03-15', '10.00')->assertConflict()->assertJsonPath('code', 'account_archived');
        $this->assertSame(['2026-03-15'], $this->waiting());
    }

    // --- Ekstre ---

    public function test_a_statement_row_settles_the_waiting_bill(): void
    {
        $rule = $this->rule('2026-03-15');
        // Tahminden çok farklı tutar da aynı faturadır; işyeri uymuyorsa tutar eşit olsa da bağlanmaz.
        $this->assertSame(['—', '2026-03-15'], $this->expected([['2026-03-15', 'MIGROS KADIKOY', '400.00'], ['2026-03-17', 'ENERJISA ISTANBUL', '1890.45']]));

        $row = $this->preview([['2026-03-17', 'ENERJISA ISTANBUL', '1890.45']])[0];
        $this->assertSame([false, $this->bills->id], [$row['duplicate'], $row['category_id']]);
        $link = ['recurring_rule_id' => $row['expected']['rule_id'], 'recurring_occurrence_on' => $row['expected']['date']];
        $this->import(['date' => '2026-03-17', 'amount' => '1890.45', 'description' => 'ENERJISA', ...$link])->assertCreated();

        $transaction = Transaction::firstOrFail();
        $this->assertSame(['import', $rule->id, '2026-03-15'], [$transaction->source, $transaction->recurring_rule_id, $transaction->recurring_occurrence_on->toDateString()]);
        $this->assertSame([[], 189045], [$this->waiting(), $rule->refresh()->amount->minor]);

        // Bağlantı ikinci kez kullanılamaz; satır da yazılmaz.
        $this->import(['date' => '2026-03-18', 'amount' => '5.00', ...$link])->assertConflict()->assertJsonPath('code', 'occurrence_settled');
        $this->assertSame(1, Transaction::count());
        $this->assertSame(['same_day'], array_column($this->preview([['2026-03-17', 'ENERJISA ISTANBUL', '1890.45']]), 'duplicate_reason'));
    }

    public function test_a_short_generic_name_is_matched_as_a_whole(): void
    {
        $this->rule('2026-03-15', name: 'Su faturası');
        $this->assertSame(['—', '—', '2026-03-15'], $this->expected([['2026-03-16', 'DOGALGAZ FATURASI', '90.00'], ['2026-03-16', 'SUPERMARKET', '90.00'], ['2026-03-16', 'SU FATURASI ISKI', '90.00']]));
        RecurringRule::query()->delete();
        $this->rule('2026-03-15', name: 'Fatura');
        $this->assertSame(['—'], $this->expected([['2026-03-16', 'ELEKTRIK FATURA', '90.00']]));
    }

    public function test_a_charge_before_the_rule_day_is_not_written_again(): void
    {
        $rule = $this->rule('2026-03-22', false, 'Netflix', '199.00');
        $this->assertSame(['2026-03-22'], $this->expected([['2026-03-20', 'NETFLIX.COM', '249.00']]));
        $this->assertSame(['2026-03-22?'], $this->expected([['2026-03-20', 'BASKA AD', '199.00']]));
        $this->import(['date' => '2026-03-20', 'amount' => '249.00', 'description' => 'NETFLIX.COM', 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => '2026-03-22'])->assertCreated();

        $this->now('2026-03-23');
        app(GenerateRecurringTransactions::class)->handle($rule->refresh());
        $this->assertSame([24900], Transaction::all()->map(fn (Transaction $t) => $t->amount->minor)->all());
        // Sabit tutarlı kuralın tutarı kendiliğinden değişmez.
        $this->assertSame(['2026-04-22', 19900], [$rule->refresh()->next_run_on->toDateString(), $rule->amount->minor]);
    }

    public function test_a_row_cannot_settle_a_foreign_or_mismatched_payment(): void
    {
        $rule = $this->rule('2026-03-15');
        $link = ['date' => '2026-03-17', 'amount' => '5.00', 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => '2026-03-15'];
        $this->import([...$link, 'type' => 'income'])->assertUnprocessable();
        $this->import([...$link, 'recurring_occurrence_on' => null])->assertUnprocessable();

        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id]);
        $category = Category::factory()->create(['user_id' => $other->id]);
        $this->actingAs($other)->withHeader('Idempotency-Key', 'yabanci')->postJson('/api/v1/imports', [
            'account_id' => $theirs->id, 'rows' => [['type' => 'expense', 'category_id' => $category->id, ...$link]],
        ])->assertConflict();
        $this->assertSame([['2026-03-15'], 0], [$this->waiting(), Transaction::count()]);
    }

    // --- SMS ---

    public function test_an_sms_settles_the_waiting_bill(): void
    {
        $rule = $this->rule('2026-03-15');
        $message = 'Sayin AYSE KAYA, ****1234 kartinizla 16.03.2026 ENERJISA isyerinde 812,40 TL harcama yapilmistir. Kullanilabilir limitiniz 4.900,00 TL.';
        $this->actingAs($this->user)->postJson('/api/v1/sms/preview', ['messages' => [$message]])->assertOk()
            ->assertJsonPath('data.items.0.expected', ['rule_id' => $rule->id, 'date' => '2026-03-15', 'description' => 'Enerjisa elektrik', 'amount' => '400.00', 'amount_varies' => true])
            ->assertJsonPath('data.items.0.category_id', $this->bills->id);

        $this->actingAs($this->user)->post('/sms/oku', ['text' => $message])->assertOk()->assertSee('name="sms[0][link]"', false);
        $row = ['message' => $message, 'include' => '1', 'action' => 'record', 'type' => 'expense', 'amount_index' => '0', 'amount' => '', 'account_id' => (string) $this->bank->id,
            'category_id' => (string) $this->bills->id, 'date' => '2026-03-16', 'description' => '', 'recurring_rule_id' => (string) $rule->id, 'recurring_occurrence_on' => '2026-03-15', 'link' => '1'];
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [[...$row, 'type' => 'income']]])->assertUnprocessable()->assertSee(__('errors.sms.otherAccount'));
        $this->assertSame(['2026-03-15'], $this->waiting());
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$row]])->assertRedirect(route('transactions.index'));
        $this->assertSame([[], 81240, 'sms'], [$this->waiting(), Transaction::firstOrFail()->amount->minor, Transaction::firstOrFail()->source]);
    }

    // --- Web ---

    public function test_the_page_takes_the_amount(): void
    {
        $rule = $this->rule('2026-02-15');
        $url = fn (string $day) => "/recurring/{$rule->id}/bekleyen/{$day}";
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee(trans_choice('web.recurring.waiting', 2, ['count' => 2]));
        $this->actingAs($this->user)->from('/recurring')->post($url('2026-02-15'), ['amount' => 'abc'])->assertSessionHasErrors('amount', null, "bekleyen-{$rule->id}-2026-02-15");
        $this->actingAs($this->user)->post($url('2026-02-15'), ['amount' => '1.234,56', 'date' => '2026-02-18'])->assertRedirect('/recurring')->assertSessionHasNoErrors();
        $this->assertSame([123456, '2026-02-18'], [Transaction::firstOrFail()->amount->minor, Transaction::firstOrFail()->date->toDateString()]);
        $this->actingAs($this->user)->post($url('2026-02-15'), ['amount' => '5'])->assertSessionHasErrors('form');
        $this->actingAs($this->user)->post($url('2026-03-15').'/atla')->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->post($url('2026-04-15').'/atla')->assertNotFound();
        $this->assertSame([[], 1], [$this->waiting(), Transaction::count()]);
        $this->actingAs($this->user)->get('/recurring')->assertOk()->assertSee(__('recurring.pending.none'))->assertDontSee(__('recurring.pending.title'));
    }

    public function test_the_import_page_links_unless_unchecked(): void
    {
        foreach ([['1', []], ['0', ['2026-03-15']]] as [$link, $left]) {
            RecurringRule::query()->delete();
            Transaction::query()->delete();
            $this->rule('2026-03-15');
            $this->actingAs($this->user)->post('/import/onizleme', ['account_id' => $this->bank->id,
                'file' => UploadedFile::fake()->createWithContent('e.csv', "Tarih;Açıklama;Tutar\n16.03.2026;ENERJISA;-249,00\n")]);
            $this->actingAs($this->user)->get('/import')->assertOk()->assertSee('name="link[1]"', false);
            $this->actingAs($this->user)->post('/import/kaydet', ['token' => ImportDraft::get($this->user->id)['token'], 'link' => [1 => $link]])->assertRedirect(route('transactions.index'));
            $this->assertSame([$left, 1], [$this->waiting(), Transaction::count()], $link);
        }
    }
}
