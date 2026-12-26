<?php

namespace Tests\Feature\Web;

use App\Domain\Money\Money;
use App\Http\Middleware\SubmitOnce;
use App\Jobs\SendPaymentReminders;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\AccountService;
use App\Services\Debts\Loans;
use App\Services\Import\ImportPreview;
use App\Services\NetWorth\NetWorth;
use App\Services\Planning\CashflowForecast;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Borçlar (ADR 0043): krediler, kişilerle borç, hesap ve net varlık bağı, yetki, gizlilik. */
class DebtPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->day('2026-12-17');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'type' => 'bank', 'opening_balance' => '100000', 'created_at' => '2026-01-05 10:00:00']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Faizler']);
    }

    private function day(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    private function send(string $method, string $url, array $data = []): TestResponse
    {
        if ($method === 'POST') {
            $data[SubmitOnce::FIELD] ??= Str::random(40);
        }

        return $this->actingAs($this->user->fresh())->call($method, $url, $data);
    }

    private function balance(?Account $account = null): int
    {
        return app(AccountService::class)->balanceOf(($account ?? $this->bank)->fresh())->minor;
    }

    private function net(): int
    {
        $h = app(NetWorth::class)->for($this->user->id, 'TRY', 6);

        return end($h['points'])['net'];
    }

    /** @param  array<string, mixed>  $data */
    private function person(array $data = []): PersonalDebt
    {
        $this->send('POST', '/debts', [
            'direction' => 'lent', 'person' => 'Ayşe', 'amount' => '5.000,00', 'currency' => 'TRY', 'opened_on' => '2026-12-01', 'due_on' => '2026-12-20', 'account_id' => $this->bank->id, ...$data,
        ])->assertRedirect('/debts')->assertSessionHasNoErrors();

        return PersonalDebt::latest('id')->firstOrFail();
    }

    /** 12.000 ₺, 12 × 1.200 ₺; ilk taksit 17 Ocak 2027. @param  array<string, mixed>  $data */
    private function loan(array $data = []): Loan
    {
        $response = $this->send('POST', '/debts/kredi', $this->loanInput($data))->assertSessionHasNoErrors();
        $loan = Loan::latest('id')->firstOrFail();
        $response->assertRedirect("/debts/kredi/{$loan->id}");

        return $loan;
    }

    /** @param  array<string, mixed>  $data */
    private function loanInput(array $data = []): array
    {
        return [
            'name' => 'İhtiyaç kredisi', 'amount' => '12.000,00', 'installment' => '1.200,00', 'installment_count' => 12, 'first_due_on' => '2027-01-17',
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, ...$data,
        ];
    }

    private function runLoans(string $day): void
    {
        $this->day($day);
        $this->artisan('finance:post-loans')->assertSuccessful();
    }

    public function test_money_lent_leaves_the_account_but_is_not_an_expense(): void
    {
        $net = $this->net();
        $debt = $this->person();

        $this->assertSame(9_500_000, $this->balance());
        $this->assertSame($net, $this->net());
        $this->assertSame(0, Transaction::count());
        $transfer = Transfer::sole();
        $this->assertSame([$this->bank->id, null], [$transfer->from_account_id, $transfer->to_account_id]);
        // Hesap hareketleri her yerde görünür; kişi adı orada yazmaz.
        $this->assertStringNotContainsString('Ayşe', (string) $transfer->description);

        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '2.000', 'paid_on' => '2026-12-10', 'account_id' => $this->bank->id])->assertSessionHasNoErrors()->assertRedirect("/debts/{$debt->id}");
        $this->assertSame(9_700_000, $this->balance());
        $this->assertSame($net, $this->net());
        $this->send('GET', '/debts')->assertOk()->assertSee('Ayşe')->assertSeeText('₺3.000,00')->assertSeeText('₺5.000,00 borçtan kalan');

        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '3.000,01', 'paid_on' => '2026-12-17'])->assertSessionHasErrors('amount');
        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '3000', 'paid_on' => '2026-12-17'])->assertSessionHasNoErrors();
        $this->assertSame(0, $debt->fresh()->remaining());
        $this->send('GET', "/debts/{$debt->id}")->assertOk()->assertSee('Bu borç kapandı.')->assertDontSee('Ödemeyi kaydet');
    }

    public function test_borrowed_money_enters_the_account_and_deleting_restores_it(): void
    {
        $net = $this->net();
        $debt = $this->person(['direction' => 'borrowed']);
        $this->assertSame(10_500_000, $this->balance());
        $this->assertSame($net, $this->net());

        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '1000', 'paid_on' => '2026-12-17', 'account_id' => $this->bank->id]);
        $this->assertSame(10_400_000, $this->balance());
        $payment = PersonalDebtPayment::sole();
        $this->send('DELETE', "/debts/{$debt->id}/odeme/{$payment->id}")->assertSessionHasNoErrors();
        $this->assertSame(10_500_000, $this->balance());

        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '1000', 'paid_on' => '2026-12-17', 'account_id' => $this->bank->id]);
        $this->send('DELETE', "/debts/{$debt->id}", ['_confirmed' => '1'])->assertRedirect('/debts')->assertSessionHasNoErrors();
        $this->assertSame(10_000_000, $this->balance());
        $this->assertSame([0, 0, 0], [PersonalDebt::count(), PersonalDebtPayment::count(), Transfer::count()]);
        $this->assertTrue(AuditLog::where('action', 'personal_debt.deleted')->exists());
    }

    public function test_person_details_can_be_edited_but_not_the_amount(): void
    {
        $debt = $this->person();
        $this->send('PUT', "/debts/{$debt->id}", ['person' => 'Ayşe K.', 'due_on' => '', 'note' => 'Kira için', 'amount' => '1', 'direction' => 'borrowed'])->assertSessionHasNoErrors();

        $debt->refresh();
        $this->assertSame(['Ayşe K.', null, 'Kira için', 500_000, 'lent'], [$debt->person, $debt->due_on, $debt->note, $debt->amount_minor, $debt->direction]);
        $this->send('PUT', "/debts/{$debt->id}", ['person' => 'A', 'due_on' => '2026-11-30'])->assertSessionHasErrors('due_on');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidDebts(): array
    {
        return [
            'gelecek gün' => [['opened_on' => '2026-12-18'], 'opened_on'],
            'geri ödeme önce' => [['due_on' => '2026-11-01'], 'due_on'],
            'sıfır' => [['amount' => '0'], 'amount'],
            'yön' => [['direction' => 'x'], 'direction'],
            'birim hesaba uymuyor' => [['currency' => 'USD'], 'account_id'],
            'adsız' => [['person' => '  '], 'person'],
            'dizi' => [['person' => ['a'], 'amount' => ['1']], 'person'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidDebts')]
    public function test_invalid_debts_are_rejected(array $data, string $field): void
    {
        $this->send('POST', '/debts', ['direction' => 'lent', 'person' => 'Ayşe', 'amount' => '100', 'currency' => 'TRY', 'opened_on' => '2026-12-01', 'account_id' => $this->bank->id, ...$data])
            ->assertSessionHasErrors($field);
        $this->assertSame([0, 0], [PersonalDebt::count(), Transfer::count()]);
    }

    public function test_loan_payment_splits_into_principal_and_interest(): void
    {
        $net = $this->net();
        $loan = $this->loan(['deposit_account_id' => $this->bank->id, 'opened_on' => '2026-12-17']);
        $this->assertSame(11_200_000, $this->balance());
        $this->assertSame($net, $this->net()); // Kredi parası zenginleştirmez.
        $this->assertSame(0, LoanPayment::count());

        $this->runLoans('2027-01-16');
        $this->assertSame(0, LoanPayment::count());
        $this->runLoans('2027-01-17');
        $this->runLoans('2027-01-17'); // İkinci çalıştırma yeniden yazmaz.

        $payment = LoanPayment::sole();
        $this->assertSame(120_000, $payment->principal_minor + $payment->interest_minor);
        $this->assertGreaterThan(0, $payment->interest_minor);
        $this->assertSame(11_200_000 - 120_000, $this->balance());
        $interest = Transaction::sole();
        $this->assertSame([$payment->interest_minor, 'expense', $loan->id, 'loan', $this->category->id], [$interest->amount->minor, $interest->type, $interest->loan_id, $interest->source, $interest->category_id]);
        $this->assertSame('İhtiyaç kredisi (1/12) faizi', $interest->description);
        // Net varlığı yalnızca faiz azaltır.
        $this->assertSame($net - $payment->interest_minor, $this->net());

        $this->send('GET', "/debts/kredi/{$loan->id}")->assertOk()->assertSeeText('1/12')->assertSeeText('11 taksit kaldı');
    }

    public function test_missed_days_are_posted_in_order_until_the_loan_ends(): void
    {
        $loan = $this->loan(['first_due_on' => '2027-01-31', 'installment_count' => 12]);
        $this->runLoans('2028-03-01');

        $loan->refresh();
        $this->assertSame('2027-12-31', $loan->closed_on->toDateString());
        $this->assertNull($loan->next_due_on);
        $payments = LoanPayment::orderBy('number')->get();
        $this->assertSame(range(1, 12), $payments->pluck('number')->all());
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], $payments->take(3)->map(fn (LoanPayment $p) => $p->paid_on->toDateString())->all());
        $this->assertSame(1_200_000, (int) $payments->sum('principal_minor'));
        $this->assertSame(240_000, (int) $payments->sum('interest_minor'));
        $this->assertSame(10_000_000 - 1_440_000, $this->balance());
        $this->send('GET', '/debts')->assertOk()->assertSee('31 Aralık 2027 tarihinde bitti');
        $this->send('GET', "/debts/kredi/{$loan->id}")->assertOk()->assertDontSee('Taksit dışında ödedim');
    }

    public function test_past_installments_count_as_paid_without_touching_the_account(): void
    {
        $loan = $this->loan(['first_due_on' => '2026-10-17']);

        // 17 Ekim ve 17 Kasım ödenmiş sayılır, bugünkü taksit hesaptan düşer.
        $this->assertSame(3, $loan->paid_count);
        $this->assertSame([null, null], LoanPayment::where('number', '<', 3)->pluck('transfer_id')->all());
        $this->assertSame(10_000_000 - 120_000, $this->balance());
        $this->assertSame('2026-09-17', $loan->opened_on->toDateString());
    }

    public function test_past_installments_can_be_taken_from_the_account(): void
    {
        $this->loan(['first_due_on' => '2026-10-17', 'post_past' => '1']);
        $this->assertSame(10_000_000 - 360_000, $this->balance());
    }

    public function test_extra_payment_shortens_the_loan_and_can_be_undone(): void
    {
        $loan = $this->loan();
        $this->runLoans('2027-02-20');
        $before = $loan->fresh();
        $balance = $this->balance();

        $this->send('POST', "/debts/kredi/{$loan->id}/odeme", ['amount' => '3000', 'paid_on' => '2027-02-20', 'effect' => 'shorter'])->assertSessionHasNoErrors();
        $after = $loan->fresh();
        $this->assertSame($before->remaining() - 300_000, $after->remaining());
        $this->assertSame($balance - 300_000, $this->balance());
        $this->assertSame(120_000, $after->installment_minor);
        $this->assertLessThan(12, $after->totalCount());
        $this->assertSame('2027-03-17', $after->next_due_on->toDateString());
        $this->assertSame($before->schedule()->basisPoints(), $after->schedule()->basisPoints());

        // Sonraki taksit kaldığı numaradan sürer.
        $this->send('DELETE', "/debts/kredi/{$loan->id}/son-odeme")->assertSessionHasNoErrors();
        $this->assertSame($balance, $this->balance());
        $this->assertSame($before->only(Loan::PLAN_FIELDS), $loan->fresh()->only(Loan::PLAN_FIELDS));

        $this->send('POST', "/debts/kredi/{$loan->id}/odeme", ['amount' => '3000', 'paid_on' => '2027-02-20', 'effect' => 'lighter'])->assertSessionHasNoErrors();
        $lighter = $loan->fresh();
        $this->assertSame(12, $lighter->totalCount());
        $this->assertLessThan(120_000, $lighter->installment_minor);
        $this->runLoans('2027-03-17');
        $this->assertSame(3, LoanPayment::max('number'));
        // Üstüne taksit yazılınca ara ödeme artık geri alınamaz.
        $this->send('DELETE', "/debts/kredi/{$loan->id}/son-odeme")->assertSessionHasErrors('form');

        $this->runLoans('2028-01-01');
        $this->assertSame('2027-12-17', $loan->fresh()->closed_on->toDateString());
        $this->assertSame(1_200_000, (int) LoanPayment::sum('principal_minor'));
    }

    public function test_early_payoff_writes_the_difference_as_interest(): void
    {
        $loan = $this->loan();
        $left = $loan->remaining();
        $pay = fn (string $amount, string $effect, string $day = '2026-12-17') => $this->send('POST', "/debts/kredi/{$loan->id}/odeme", ['amount' => $amount, 'paid_on' => $day, 'effect' => $effect]);

        $pay('11999,99', 'close')->assertSessionHasErrors('amount');
        $pay('12000', 'shorter')->assertSessionHasErrors('amount');
        $pay('100', 'shorter', '2026-12-16')->assertSessionHasErrors(['paid_on']);
        $this->assertSame(0, LoanPayment::count());

        $pay('12150', 'close')->assertSessionHasNoErrors();
        $this->assertSame([$left, 15_000], [LoanPayment::sole()->principal_minor, LoanPayment::sole()->interest_minor]);
        $this->assertSame(10_000_000 - 1_215_000, $this->balance());
        $this->assertSame(0, $loan->fresh()->remaining());
        $this->send('GET', "/debts/kredi/{$loan->id}")->assertOk()->assertSee('Erken kapama');
        $pay('10', 'shorter')->assertSessionHasErrors('form');

        $this->send('DELETE', "/debts/kredi/{$loan->id}/son-odeme")->assertSessionHasNoErrors();
        $this->assertSame([$left, null, 10_000_000, '2027-01-17'], [$loan->fresh()->remaining(), $loan->fresh()->closed_on, $this->balance(), $loan->fresh()->next_due_on->toDateString()]);
        $pay('12150', 'close')->assertSessionHasNoErrors();
        $this->runLoans('2027-05-01');
        $this->assertSame(1, LoanPayment::count());
    }

    public function test_deleting_a_loan_removes_everything_it_wrote(): void
    {
        $loan = $this->loan(['deposit_account_id' => $this->bank->id]);
        $this->runLoans('2027-03-20');
        $this->send('POST', "/debts/kredi/{$loan->id}/odeme", ['amount' => '1000', 'paid_on' => '2027-03-20', 'effect' => 'shorter']);
        $this->assertSame(5, Transfer::count());

        $this->send('DELETE', "/debts/kredi/{$loan->id}", ['_confirmed' => '1'])->assertRedirect('/debts')->assertSessionHasNoErrors();
        $this->assertSame(10_000_000, $this->balance());
        $this->assertSame([0, 0, 0, 0], [Loan::count(), LoanPayment::count(), Transfer::count(), Transaction::count()]);
        $this->assertTrue(AuditLog::where('action', 'loan.deleted')->exists());
    }

    public function test_linked_records_cannot_be_changed_alone(): void
    {
        $loan = $this->loan(['first_due_on' => '2026-12-17']);
        $debt = $this->person();
        $principal = LoanPayment::sole()->transfer_id;
        $interest = Transaction::sole();

        foreach ([$principal, $debt->transfer_id] as $transfer) {
            $this->send('DELETE', "/transfers/{$transfer}")->assertSessionHasErrors(['transfer' => __('accounts.transfers.debtHint')]);
            $this->assertNotNull(Transfer::find($transfer));
        }
        $this->send('DELETE', "/transactions/{$interest->id}")->assertSessionHasErrors('form');
        $this->assertNotNull($interest->fresh());
        $this->send('GET', "/transactions/{$interest->id}/duzenle")->assertOk()->assertSee('kredinin faizi');
        $this->send('GET', '/transactions')->assertOk()->assertSee('· kredi', false);

        Sanctum::actingAs($this->user->fresh());
        $this->deleteJson("/api/v1/transfers/{$principal}")->assertStatus(409)->assertJsonPath('code', 'debt_linked');
        $this->deleteJson("/api/v1/transactions/{$interest->id}")->assertStatus(409)->assertJsonPath('code', 'loan_managed');
        $this->putJson("/api/v1/transactions/{$interest->id}", [
            'type' => 'expense', 'amount' => '1.00', 'date' => '2026-12-17', 'category_id' => $this->category->id, 'account_id' => $this->bank->id,
        ])->assertStatus(409);
        $rows = collect($this->getJson('/api/v1/transfers')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame([$loan->id, null], [$rows[$principal]['loan_id'], $rows[$principal]['personal_debt_id']]);
        $this->assertSame([null, $debt->id], [$rows[$debt->transfer_id]['loan_id'], $rows[$debt->transfer_id]['personal_debt_id']]);
    }

    public function test_remaining_payments_reach_the_calendar_and_the_forecast(): void
    {
        $this->loan();
        $this->person(['direction' => 'borrowed', 'person' => 'Mert', 'due_on' => '2026-12-28', 'account_id' => null]);
        $this->person(['person' => 'Ayşe', 'due_on' => '2026-12-29', 'account_id' => null]);

        $f = app(CashflowForecast::class)->forecast($this->user->id, 90)[0];
        $this->assertSame([['debt', 500_000], ['loan', 120_000], ['loan', 120_000], ['loan', 120_000]], array_map(fn (array $i) => [$i['source'], $i['amount_minor']], $f['items']));
        $this->assertSame(0, $f['planned_income_minor']); // Alacak kesin değildir.

        $this->send('GET', '/calendar?ay=2026-12')->assertOk();
        Sanctum::actingAs($this->user->fresh());
        $kinds = collect($this->getJson('/api/v1/calendar?month=2026-12')->assertOk()->json('data.events'))->pluck('kind', 'title')->all();
        $this->assertSame(['Mert' => 'debt', 'Ayşe' => 'receivable'], $kinds);
        $this->send('GET', '/cashflow?gun=90')->assertOk()->assertSee('İhtiyaç kredisi (1/12)');
    }

    /** Kredi faizi değişken harcama sayılmaz; taksitiyle iki kez düşerdi. */
    public function test_loan_interest_is_not_variable_spending(): void
    {
        $this->loan(['first_due_on' => '2026-09-05', 'post_past' => '1']);
        $this->assertGreaterThan(0, (int) Transaction::sum('amount_minor'));
        $f = app(CashflowForecast::class)->forecast($this->user->id, 30)[0];
        $this->assertSame(['low' => 0, 'expected' => 0, 'high' => 0], $f['daily_variable_minor']);
    }

    public function test_reminders_cover_loans_and_people(): void
    {
        Notification::fake();
        $this->user->update(['payment_reminder_days' => 7]);
        $this->loan(['first_due_on' => '2026-12-20']);
        $this->person(['direction' => 'borrowed', 'person' => 'Mert']);
        $this->person();
        $this->person(['person' => 'Geçmiş', 'due_on' => '2026-12-05']);

        SendPaymentReminders::dispatchSync($this->user->id, '2026-12-17');
        SendPaymentReminders::dispatchSync($this->user->id, '2026-12-17');
        Queue::fake();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Queue::assertPushed(SendPaymentReminders::class, fn (SendPaymentReminders $job) => $job->debts && ! $job->cards);
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $this->assertEqualsCanonicalizing(['loan', 'debt', 'receivable'], array_column($n->items, 'kind'));
            // Uygulama içi bildirim gizlilik modunda da okunur: ad yalnızca e-postada.
            $this->assertStringNotContainsString('Mert', json_encode($n->toArray($this->user), JSON_UNESCAPED_UNICODE));
            $this->assertStringContainsString('Mert (geri ödeyeceğin borç)', implode("\n", $n->toMail($this->user)->introLines));

            return true;
        });
    }

    public function test_replacing_a_hand_kept_debt_does_not_count_it_twice(): void
    {
        $item = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'Kredi', 'kind' => 'loan', 'currency' => 'TRY']);
        $item->values()->create(['valued_on' => '2026-09-01', 'amount_minor' => 1_200_000]);
        $net = $this->net();

        $this->loan(['replaces_id' => $item->id, 'opened_on' => '2026-09-01', 'first_due_on' => '2027-01-17']);
        $this->assertSame($net, $this->net());
        $this->assertSame('2026-12-17', $item->fresh()->closed_on->toDateString());
        // Geçmiş aylar eski kalemle aynı kalır.
        $points = app(NetWorth::class)->for($this->user->id, 'TRY', 3)['points'];
        $this->assertSame(array_fill(0, 4, 1_200_000), array_column($points, 'debts'));
        $this->send('GET', '/net-worth')->assertOk()->assertSee('İhtiyaç kredisi');

        $this->send('POST', '/debts/kredi', $this->loanInput(['replaces_id' => $item->id]))->assertSessionHasErrors('replaces_id');
    }

    public function test_schedule_follows_plan_changes_on_the_same_object(): void
    {
        $loan = $this->loan();
        $before = $loan->remaining();
        app(Loans::class)->payExtra($loan, 300_000, '2026-12-17', Loans::SHORTER);
        $this->assertSame($before - 300_000, $loan->refresh()->remaining());
    }

    /** Form atlansa bile servis başkasının net varlık kalemini kapatmaz. */
    public function test_service_refuses_another_users_item(): void
    {
        $stranger = User::factory()->create();
        $item = NetWorthItem::create(['user_id' => $stranger->id, 'name' => 'Kredi', 'kind' => 'loan', 'currency' => 'TRY']);
        try {
            app(Loans::class)->create($this->user->id, [
                'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'name' => 'K', 'currency' => 'TRY', 'principal_minor' => 1_200_000,
                'installment_minor' => 120_000, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-12-17', 'first_due_on' => '2027-01-17',
            ], null, $item->id);
            $this->fail('Başkasının kalemi kabul edildi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('replaces_id', $e->errors());
        }
        $this->assertNull($item->fresh()->closed_on);
        $this->assertSame(0, Loan::count());
    }

    public function test_payments_wait_while_the_account_is_archived(): void
    {
        $loan = $this->loan();
        $this->bank->update(['archived_at' => now()]);
        $this->runLoans('2027-02-18');
        $this->assertSame(0, LoanPayment::count());
        $this->send('GET', "/debts/kredi/{$loan->id}")->assertOk()->assertSee('hesap arşivde');

        $other = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Yeni', 'type' => 'bank', 'opening_balance' => '50000']);
        $this->send('PUT', "/debts/kredi/{$loan->id}", ['name' => 'Kredi', 'account_id' => $other->id, 'category_id' => ''])->assertSessionHasNoErrors();
        $this->runLoans('2027-02-18');
        $this->assertSame(2, LoanPayment::count());
        $this->assertSame(5_000_000 - 240_000, $this->balance($other));
        // Kategori seçilmeyince "Kredi faizi" bir kez açılır.
        $this->assertSame('Kredi faizi', $loan->fresh()->category->name);
    }

    public function test_bank_statement_row_matches_the_split_payment(): void
    {
        $this->loan(['first_due_on' => '2026-12-17']);
        $row = fn (string $amount) => ['line' => 1, 'date' => '2026-12-17', 'description' => 'KREDI TAKSIT', 'type' => 'expense', 'amount' => $amount, 'error' => null];
        $preview = app(ImportPreview::class)->annotate($this->bank, [$row('1200.00'), $row('1200.00')]);

        $this->assertSame(['transfer', null], array_column($preview, 'duplicate_reason'));
    }

    public function test_warns_when_the_same_payment_is_also_recurring(): void
    {
        $loan = $this->loan();
        $this->send('GET', "/debts/kredi/{$loan->id}")->assertDontSee('iki kez sayılır');
        RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => Money::ofMinor(120_000, $this->bank->opening_balance->currency), 'description' => 'Kredi ödemesi', 'frequency' => 'monthly', 'start_date' => '2027-01-17']);
        $this->send('GET', "/debts/kredi/{$loan->id}")->assertSee('iki kez sayılır')->assertSee('Kredi ödemesi');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidLoans(): array
    {
        return [
            'taksitler yetmiyor' => [['installment' => '999'], 'installment'],
            'aşırı oran' => [['installment' => '500000'], 'installment'],
            'çok taksit' => [['installment_count' => 361], 'installment_count'],
            'uzak başlangıç' => [['first_due_on' => '2027-12-18'], 'first_due_on'],
            'çekim taksitten sonra' => [['first_due_on' => '2026-12-01', 'opened_on' => '2026-12-05'], 'opened_on'],
            'hesapsız' => [['account_id' => ''], 'account_id'],
            'dizi' => [['amount' => ['1'], 'installment' => ['1']], 'amount'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidLoans')]
    public function test_invalid_loans_are_rejected(array $data, string $field): void
    {
        $this->send('POST', '/debts/kredi', $this->loanInput($data))->assertSessionHasErrors($field);
        $this->assertSame(0, Loan::count());
    }

    public function test_a_credit_card_cannot_pay_a_loan(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card', 'opening_balance' => '0']);
        $this->send('POST', '/debts/kredi', $this->loanInput(['account_id' => $card->id]))->assertSessionHasErrors('account_id');
        $this->send('POST', '/debts', ['direction' => 'lent', 'person' => 'A', 'amount' => '1', 'currency' => 'TRY', 'opened_on' => '2026-12-01', 'account_id' => $card->id])->assertSessionHasErrors('account_id');
        $this->assertSame(0, Transfer::count());
    }

    public function test_payoff_trial_stays_out_of_the_url_and_the_database(): void
    {
        $this->send('GET', '/debts/fazladan')->assertRedirect('/debts');
        $this->loan();
        $this->loan(['name' => 'Küçük kredi', 'amount' => '2000', 'installment' => '400', 'installment_count' => 6]);
        $this->send('GET', '/debts/fazladan')->assertOk()->assertSee('Bir tutar yaz');
        $this->send('POST', '/debts/fazladan', ['currency' => 'TRY', 'monthly' => '', 'once' => '0'])->assertSessionHasErrors('monthly');
        $this->send('POST', '/debts/fazladan', ['currency' => 'TRY', 'monthly' => '500', 'once' => ''])->assertRedirect('/debts/fazladan')->assertSessionHasNoErrors();

        $this->send('GET', '/debts/fazladan')->assertOk()->assertSee('Önce en yüksek faizli kredi')->assertSee('Önce en küçük borç')->assertSee('En az faiz')->assertSee('ay erken biter');
        $this->assertSame(0, LoanPayment::count());
    }

    public function test_other_users_records_look_missing(): void
    {
        $loan = $this->loan();
        $debt = $this->person();
        $this->send('POST', "/debts/{$debt->id}/odeme", ['amount' => '10', 'paid_on' => '2026-12-17']);
        $payment = PersonalDebtPayment::sole();
        $mine = $this->user;
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $own = $this->person(['account_id' => null]);

        foreach ([
            ['GET', "/debts/{$debt->id}"], ['PUT', "/debts/{$debt->id}", ['person' => 'x']], ['DELETE', "/debts/{$debt->id}"],
            ['POST', "/debts/{$debt->id}/odeme", ['amount' => '1', 'paid_on' => '2026-12-17']],
            ['DELETE', "/debts/{$debt->id}/odeme/{$payment->id}"], ['DELETE', "/debts/{$own->id}/odeme/{$payment->id}"],
            ['GET', "/debts/kredi/{$loan->id}"], ['DELETE', "/debts/kredi/{$loan->id}"], ['DELETE', "/debts/kredi/{$loan->id}/son-odeme"],
            ['POST', "/debts/kredi/{$loan->id}/odeme", ['amount' => '1', 'paid_on' => '2026-12-17', 'effect' => 'shorter']],
        ] as $request) {
            $this->send(...$request)->assertNotFound();
        }
        // Başkasının hesabı, kategorisi ve net varlık kalemi seçilemez.
        $this->send('POST', '/debts', ['direction' => 'lent', 'person' => 'A', 'amount' => '1', 'currency' => 'TRY', 'opened_on' => '2026-12-01', 'account_id' => $this->bank->id])->assertSessionHasErrors('account_id');
        $this->send('POST', '/debts/kredi', $this->loanInput())->assertSessionHasErrors(['account_id', 'category_id']);
        $this->send('GET', '/debts')->assertOk()->assertDontSee('İhtiyaç kredisi');

        $this->assertSame('Ayşe', $debt->fresh()->person);
        $this->assertSame(2, Transfer::where('user_id', $mine->id)->count() + 1);
    }

    public function test_privacy_mode_hides_names_and_amounts(): void
    {
        $loan = $this->loan();
        $debt = $this->person(['direction' => 'borrowed', 'note' => 'Gizli not']);
        $this->person(['person' => 'Fatma', 'due_on' => '2026-12-21']);
        $this->send('POST', '/debts/fazladan', ['currency' => 'TRY', 'monthly' => '777', 'once' => '']);

        foreach (['/debts', "/debts/{$debt->id}", "/debts/kredi/{$loan->id}", '/debts/fazladan', '/calendar?ay=2026-12&gun=2026-12-20', '/calendar?ay=2026-12&gun=2026-12-21', '/cashflow?gun=90', '/accounts', '/net-worth'] as $url) {
            $html = $this->actingAs($this->user->fresh())->withCookie('privacy', 'on')->get($url)->assertOk()->getContent();
            foreach (['Ayşe', 'Fatma', 'Gizli not', '5.000,00', '5000,00', '1.200,00', '12.000,00', '777'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "{$url}: {$secret}");
            }
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $x = '<script>alert(1)</script>';
        $debt = $this->person(['person' => $x, 'note' => $x]);
        $loan = $this->loan(['name' => $x]);
        $this->send('POST', '/debts/fazladan', ['currency' => 'TRY', 'monthly' => '10', 'once' => '']);
        foreach (['/debts', "/debts/{$debt->id}", "/debts/kredi/{$loan->id}", '/debts/fazladan', '/calendar?ay=2026-12&gun=2026-12-20', '/cashflow?gun=90', '/net-worth'] as $url) {
            $this->assertStringNotContainsString($x, (string) $this->send('GET', $url)->assertOk()->getContent(), $url);
        }
    }

    public function test_pages_in_english(): void
    {
        $this->user->update(['locale' => 'en']);
        $loan = $this->loan(['amount' => '12000', 'installment' => '1200', 'category_id' => '']);
        $debt = $this->person(['amount' => '5000']);
        $this->send('POST', '/debts/fazladan', ['currency' => 'TRY', 'monthly' => '100', 'once' => '']);
        $this->assertSame('Loan interest', $loan->category->name);
        foreach (['/debts' => 'People who owe me', "/debts/{$debt->id}" => 'They paid me', "/debts/kredi/{$loan->id}" => 'Payments left', '/debts/kredi/yeni' => 'Monthly payment', '/debts/fazladan' => 'less interest'] as $url => $text) {
            $this->send('GET', $url)->assertOk()->assertSee($text)->assertDontSee('debts.');
        }
    }
}
