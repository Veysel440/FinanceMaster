<?php

namespace Tests\Feature\Web;

use App\Actions\Transactions\ReverseTransaction;
use App\Jobs\SendPaymentReminders;
use App\Models\Account;
use App\Models\Category;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\RentTaxAnswer;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\Planning\Deadlines;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kira beyanında gerçek gider, hatırlatma ve özet (ADR 0092). */
class RentExpensesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private RentalHome $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 3]);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->home = $this->home('Daire', 360_000_00);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    private function home(string $name, int $total, ?User $user = null): RentalHome
    {
        $home = RentalHome::create(['user_id' => ($user ?? $this->user)->id, 'name' => $name, 'share_part' => 1, 'share_whole' => 1]);
        $home->totals()->create(['year' => 2026, 'amount_minor' => $total]);

        return $home;
    }

    private function answer(bool $business = false, bool $other = false): void
    {
        RentTaxAnswer::updateOrCreate(['user_id' => $this->user->id, 'year' => 2026], ['business' => $business, 'over_limit' => false, 'other_income' => $other]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function expense(int $minor, string $kind = 'repair', array $overrides = []): RentalHomeExpense
    {
        return RentalHomeExpense::create(['user_id' => $this->user->id, 'rental_home_id' => $this->home->id, 'kind' => $kind, 'spent_on' => '2026-06-01', 'amount_minor' => $minor, ...$overrides]);
    }

    private function payment(string $amount, array $overrides = []): Transaction
    {
        return Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'type' => 'expense', 'amount' => $amount, 'date' => '2026-06-01', 'description' => 'Kombi onarımı', ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), '_form' => 'gider', 'year' => '2026', 'home' => (string) $this->home->id, 'kind' => 'repair', 'spent_on' => '2026-06-01', 'amount' => '1.250,50', 'note' => 'Kombi', ...$overrides];
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return RentTaxReport::of($this->user->id, 2026, BusinessDate::today());
    }

    public function test_the_method_with_less_tax_comes_first(): void
    {
        $this->answer();
        $this->expense(108_000_00);
        // 108.000 × 302.000 ÷ 360.000 = 90.600; matrah 211.400; vergi 28.500 + 21.400 × %20.
        $this->assertSame([90_600_00, 211_400_00, 32_780_00], array_values(array_intersect_key($this->report()['real'], array_flip(['expense', 'base', 'tax']))));
        $this->actingAs($this->user)->get('/rent-tax')->assertOk()
            ->assertSeeTextInOrder(['Tahmini gelir vergisi', '32.780,00', 'Gerçek gider (indirilebilen kısım)', '90.600,00', '41.840,00', 'Gerçek giderde vergi', '9.060,00', '54.000,00']);

        RentalHomeExpense::query()->update(['amount_minor' => 10_000_00]);
        $this->get('/rent-tax')->assertSeeTextInOrder(['Tahmini gelir vergisi', '41.840,00', 'Götürü giderde vergi']);

        RentalHomeExpense::query()->update(['amount_minor' => 54_000_00]);
        $this->get('/rent-tax')->assertSeeText('İki yöntemde de vergi aynı');

        RentalHomeExpense::query()->update(['amount_minor' => 900_000_00]);
        $this->assertSame([302_000_00, 0], [$this->report()['real']['expense'], $this->report()['real']['tax']]);
    }

    public function test_only_the_years_expenses_count_and_the_price_share_stays_within_its_home(): void
    {
        $small = $this->home('Küçük', 30_000_00);
        $this->expense(1_000_00, overrides: ['spent_on' => '2025-12-31']);
        $this->expense(2_000_00, overrides: ['spent_on' => '2026-01-01']);
        $this->expense(4_000_00, overrides: ['spent_on' => '2026-12-31']);
        $this->expense(8_000_00, overrides: ['spent_on' => '2027-01-01']);
        $this->expense(100_000_00, RentalHomeExpense::PRICE_SHARE, ['rental_home_id' => $small->id]);

        $this->assertSame(36_000_00, $this->report()['actual']);
    }

    public function test_no_comparison_without_a_calculated_tax(): void
    {
        $this->expense(50_000_00);
        $this->assertNull($this->report()['real']);
        $this->answer(business: true);
        $this->assertNull($this->report()['real']);
        $this->actingAs($this->user)->get('/rent-tax')->assertOk()->assertDontSeeText('İki yöntem');
    }

    public function test_an_expense_is_added_once_and_deleted_after_confirmation(): void
    {
        $form = $this->form();
        $this->actingAs($this->user)->post('/rent-tax/giderler', $form)->assertRedirect('/rent-tax?yil=2026');
        $this->post('/rent-tax/giderler', $form);
        $expense = RentalHomeExpense::sole();
        $this->assertSame([1250_50, 'repair', '2026-06-01', 'Kombi', null], [$expense->amount_minor, $expense->kind, $expense->spent_on->toDateString(), $expense->note, $expense->transaction_id]);
        $this->get('/rent-tax')->assertSeeText('Bakım ve onarım')->assertSeeText('1.250,50');

        $this->delete('/rent-tax/giderler/'.$expense->id)->assertOk();
        $this->assertModelExists($expense);
        $this->delete('/rent-tax/giderler/'.$expense->id, ['_confirmed' => '1', 'year' => '2026'])->assertRedirect('/rent-tax?yil=2026');
        $this->assertModelMissing($expense);
    }

    public function test_a_transaction_fills_the_form_and_cannot_be_written_twice(): void
    {
        $tx = $this->payment('3000.00');
        $this->actingAs($this->user)->get("/transactions/{$tx->id}/duzenle")->assertOk()->assertSeeText('Kira gideri olarak ekle');
        $this->get('/rent-tax?islem='.$tx->id)->assertOk()->assertSee('name="transaction_id" value="'.$tx->id.'"', false)->assertSee('value="Kombi onarımı"', false)->assertSee('value="2026-06-01"', false);

        $this->post('/rent-tax/giderler', $this->form(['transaction_id' => (string) $tx->id, 'amount' => '2000']))->assertSessionHasNoErrors();
        $this->post('/rent-tax/giderler', $this->form(['transaction_id' => (string) $tx->id, 'amount' => '1000,01']))->assertSessionHasErrorsIn('gider', 'transaction_id');
        $this->post('/rent-tax/giderler', $this->form(['transaction_id' => (string) $tx->id, 'amount' => '1000']))->assertSessionHasNoErrors();

        // İade edilen kısım gider yazılamaz.
        $refunded = $this->payment('500.00');
        app(ReverseTransaction::class)->refund($refunded, ['amount' => '200', 'date' => '2026-06-02']);
        $this->post('/rent-tax/giderler', $this->form(['transaction_id' => (string) $refunded->id, 'amount' => '301']))->assertSessionHasErrorsIn('gider', 'transaction_id');

        // İşlem silinince gider kalır.
        $tx->delete();
        $this->assertSame([null, null], RentalHomeExpense::pluck('transaction_id')->all());
    }

    public function test_the_transaction_link_needs_a_home_and_a_lira_expense(): void
    {
        $tx = $this->payment('3000.00');
        $income = $this->payment('3000.00', ['type' => 'income']);
        $this->actingAs($this->user)->get("/transactions/{$income->id}/duzenle")->assertOk()->assertDontSeeText('Kira gideri olarak ekle');
        $this->get('/rent-tax?islem='.$income->id)->assertOk()->assertDontSee('name="transaction_id"', false);
        $this->get('/rent-tax?islem[]=1')->assertOk();
        $this->home->delete();
        $this->get("/transactions/{$tx->id}/duzenle")->assertOk()->assertDontSeeText('Kira gideri olarak ekle');
    }

    public function test_invalid_expenses_are_rejected(): void
    {
        $other = User::factory()->create();
        $strangerHome = $this->home('Yabancı', 1, $other);
        $strangerTx = Transaction::create(['user_id' => $other->id, 'account_id' => Account::factory()->create(['user_id' => $other->id, 'currency' => 'TRY'])->id, 'category_id' => Category::factory()->create(['user_id' => $other->id])->id, 'type' => 'expense', 'amount' => '5000', 'date' => '2026-06-01']);
        $this->actingAs($this->user);
        $cases = [['home', $strangerHome->id], ['home', ''], ['kind', 'loan_interest'], ['kind', ['x']], ['spent_on', '2025-12-31'], ['spent_on', '2027-01-01'], ['spent_on', 'dün'],
            ['amount', '0'], ['amount', '-5'], ['amount', ['1']], ['note', str_repeat('a', 121)], ['transaction_id', $strangerTx->id], ['transaction_id', 'x'], ['year', '2031'], ['year', '']];
        foreach ($cases as [$field, $value]) {
            $this->post('/rent-tax/giderler', $this->form([$field => $value]))->assertSessionHasErrorsIn('gider', $field);
        }
        // Bu yılın gideri ileri tarihli olamaz.
        $this->post('/rent-tax/giderler', $this->form(['year' => '2027', 'spent_on' => '2027-01-11']))->assertSessionHasErrorsIn('gider', 'spent_on');
        $this->assertDatabaseCount('rental_home_expenses', 0);

        $this->post('/rent-tax/giderler', $this->form(['kind' => 'price_share']))->assertSessionHasNoErrors();
        $this->post('/rent-tax/giderler', $this->form(['kind' => 'price_share']))->assertSessionHasErrorsIn('gider', 'kind');
        $this->post('/rent-tax/giderler', $this->form(['kind' => 'price_share', 'year' => '2027', 'spent_on' => '2027-01-05']))->assertSessionHasNoErrors();
    }

    public function test_another_users_expense_is_not_found(): void
    {
        $expense = $this->expense(77_777_00);
        $this->actingAs(User::factory()->create());
        $this->delete('/rent-tax/giderler/'.$expense->id, ['_confirmed' => '1'])->assertNotFound();
        $this->delete('/rent-tax/giderler/'.$expense->id)->assertNotFound();
        $this->get('/rent-tax/ozet')->assertOk()->assertDontSeeText('77.777')->assertDontSeeText('Daire');
        $this->assertModelExists($expense);
        auth()->logout();
        $this->get('/rent-tax/ozet')->assertRedirect('/login');
    }

    public function test_the_summary_lists_everything_and_respects_privacy(): void
    {
        $this->answer();
        $this->expense(108_000_00, overrides: ['note' => '<b>Kombi</b>']);
        $this->actingAs($this->user)->get('/rent-tax/ozet?yil=2026')->assertOk()->assertSeeText('2026 kira geliri özeti')->assertSeeText($this->user->name)
            ->assertSeeText('360.000,00')->assertSeeText('01.06.2026')->assertSeeText('<b>Kombi</b>')->assertDontSee('<b>Kombi</b>', false)
            ->assertSeeText('32.780,00')->assertSeeText('41.840,00')->assertSeeText('Beyanname değildir')->assertDontSeeText('rentTax.');

        $this->withCookie('privacy', 'on')->get('/rent-tax/ozet')->assertOk()->assertDontSeeText('360.000')->assertDontSeeText('32.780')->assertDontSeeText('108.000')->assertSeeText('Tutarlar gizli');
        $this->get('/rent-tax')->assertOk()->assertDontSeeText('32.780')->assertDontSeeText('108.000')->assertDontSeeText('54.000');

        $this->user->update(['locale' => 'en']);
        $this->get('/rent-tax/ozet')->assertSeeText('2026 rental income summary')->assertDontSeeText('rentTax.');
        $this->get('/rent-tax')->assertSeeText('Two methods')->assertDontSeeText('rentTax.');

        RentalHome::query()->delete();
        $this->get('/rent-tax/ozet')->assertOk();
    }

    /** @return list<array{string, int, string}> */
    private function days(string $from, string $to): array
    {
        return array_map(fn (array $d) => [$d['kind'], $d['ref_id'], $d['date']->toDateString()], app(Deadlines::class)->between($this->user->id, CarbonImmutable::parse($from), CarbonImmutable::parse($to)));
    }

    public function test_filing_and_second_instalment_days_follow_the_result(): void
    {
        // 31 Temmuz 2027 cumartesidir.
        $filing = ['rent_tax_filing', 2026, '2027-03-31'];
        $second = ['rent_tax_second', 2026, '2027-08-02'];
        $this->assertSame([$filing], $this->days('2027-01-01', '2027-12-31')); // Sorular yanıtsız, kira istisnayı aşıyor.
        $this->answer();
        $this->assertSame([$filing, $second], $this->days('2027-01-01', '2027-12-31'));
        $this->assertSame([$second], $this->days('2027-08-01', '2027-08-31'));
        $this->assertSame([], $this->days('2027-04-01', '2027-07-31'));
        $this->answer(other: true);
        $this->assertSame([$filing], $this->days('2027-01-01', '2027-12-31'));
        $this->answer();
        $this->home->totals()->update(['amount_minor' => 58_000_00]);
        $this->assertSame([], $this->days('2027-01-01', '2027-12-31'));
        // Tutarı girilmemiş yıl hatırlatılmaz; 2026'da verilen beyanname kapsam dışıdır.
        $this->home->totals()->create(['year' => 2028, 'amount_minor' => 900_000_00]);
        $this->assertSame([], $this->days('2029-01-01', '2029-12-31'));
        $this->assertSame([], $this->days('2026-01-01', '2026-12-31'));
    }

    public function test_the_filing_day_is_reminded_a_month_before_and_shown_on_the_calendar(): void
    {
        $this->answer();
        Notification::fake();
        $this->at('2027-02-28');
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Notification::assertNothingSent();
        $this->at('2027-03-01');
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $this->assertSame('Beyanname için son gün: 2026 kira beyanı', $n->toMail($this->user)->subject);
            $this->assertSame('Kira beyannamesi yaklaşıyor', $n->toArray($this->user)['title']);
            $this->assertSame('2026 kira beyanı: beyannamenin ve ilk taksidin son günü 31.03.2027 (30 gün sonra)', $n->toArray($this->user)['body']);

            return true;
        });
        $this->actingAs($this->user)->get('/calendar?ay=2027-03&gun=2027-03-31')->assertOk()->assertSeeText('Kira beyannamesi ve ilk taksit için son gün')->assertSee('/rent-tax?yil=2026', false);

        Queue::fake();
        $this->user->update(['payment_reminder_days' => 0]);
        $this->artisan('finance:send-payment-reminders');
        Queue::assertNotPushed(SendPaymentReminders::class);
    }
}
