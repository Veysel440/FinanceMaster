<?php

namespace Tests\Feature\Api;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Debts\Loans;
use App\Services\Import\ImportPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ekstre satırı ile hesaptaki kaydın eşleşmesi: her kayıt ve her kredi ödemesi en çok bir kez kullanılır (ADR 0046). */
class ImportMatchingTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2027-02-10';

    private User $user;

    private Account $bank;

    private Category $category;

    private string $asOf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '100000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    /** 12.000 ₺, 12 × 1.200 ₺; ilk taksiti self::DAY günü yazılmış kredi. @return array{0: string, 1: string} [anapara, faiz] */
    private function paidLoan(): array
    {
        $loans = app(Loans::class);
        $loan = $loans->create($this->user->id, [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'name' => 'İhtiyaç', 'currency' => 'TRY',
            'principal_minor' => 1200000, 'installment_minor' => 120000, 'installment_count' => 12, 'paid_count' => 0,
            'opened_on' => '2027-01-10', 'first_due_on' => self::DAY,
        ], null, null);
        $this->travelTo(self::DAY.' 10:00:00');
        $this->assertSame(1, $loans->postDue($loan));
        $payment = $loan->payments()->firstOrFail();
        $this->assertSame(120000, $payment->principal_minor + $payment->interest_minor);

        return [sprintf('%.2f', $payment->principal_minor / 100), sprintf('%.2f', $payment->interest_minor / 100)];
    }

    private function record(string $amount, string $description, string $source = Transaction::SOURCE_MANUAL, string $day = self::DAY): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $day, 'description' => $description, 'source' => $source]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $lines  [açıklama, tutar]
     * @return list<string> "transfer?", "yeni"… Soru işareti: belirsiz.
     */
    private function match(array $lines, string $day = self::DAY): array
    {
        $rows = [];
        foreach ($lines as $i => [$description, $amount]) {
            $rows[] = ['line' => $i + 2, 'date' => $day, 'description' => $description, 'type' => 'expense', 'amount' => $amount, 'error' => null];
        }

        return array_map(
            fn (array $r) => ($r['duplicate'] ? $r['duplicate_reason'] : 'yeni').($r['uncertain'] ? '?' : ''),
            app(ImportPreview::class)->annotate($this->bank->refresh(), $rows),
        );
    }

    public function test_one_loan_payment_covers_either_its_total_or_its_two_parts(): void
    {
        [$principal, $interest] = $this->paidLoan();

        $this->assertSame(['transfer'], $this->match([['Kredi taksiti', '1200.00']]));
        $this->assertSame(['transfer', 'transfer'], $this->match([['Anapara', $principal], ['Faiz', $interest]]));
        // Toplam satırı ödemeyi karşıladı: anapara ya da faize eşit harcamalar yenidir.
        $this->assertSame(['yeni', 'transfer', 'yeni'], $this->match([['Market', $interest], ['Kredi taksiti', '1200.00'], ['Kira', $principal]]));
    }

    public function test_purchase_equal_to_the_interest_is_not_lost(): void
    {
        [$principal, $interest] = $this->paidLoan();

        // Faiz satırı anaparanın yanındadır; aynı tutardaki alışveriş yeni kalır, seçim kullanıcıya gösterilir.
        $this->assertSame(['yeni', 'yeni', 'transfer', 'transfer?'], $this->match([['Market', $interest], ['Su', '10.00'], ['Anapara', $principal], ['Faiz', $interest]]));
        // Yalnız faize uyan tek satır: faiz de olabilir, alışveriş de.
        $this->assertSame(['transfer?', 'yeni'], $this->match([['Market', $interest], ['Kahve', $interest]]));
    }

    public function test_two_real_purchases_on_the_same_day_are_both_kept(): void
    {
        $this->assertSame(['yeni', 'yeni'], $this->match([['Kahve', '90.00'], ['Kahve', '90.00']]));

        $this->record('90.00', 'Kahve');
        $this->assertSame(['same_day', 'yeni'], $this->match([['Kahve', '90.00'], ['Kahve', '90.00']]));
        $this->record('90.00', 'Kahve');
        $this->assertSame(['same_day', 'same_day'], $this->match([['Kahve', '90.00'], ['Kahve', '90.00']]));
    }

    public function test_description_decides_which_row_is_already_recorded(): void
    {
        $this->record('90.00', 'Kahve');
        $this->assertSame(['yeni', 'same_day'], $this->match([['Eczane', '90.00'], ['KAHVE 1234', '90.00']]));
        // Açıklama ayırmıyorsa hangisinin eski olduğu bilinmez: biri atlanır, ikisi de işaretlenir.
        $this->assertSame(['same_day?', 'yeni?'], $this->match([['Eczane', '90.00'], ['Market', '90.00']]));
    }

    public function test_transfer_and_purchase_of_the_same_amount_on_one_day(): void
    {
        $other = Account::factory()->create(['user_id' => $this->user->id]);
        Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $other->id,
            'amount' => Money::of('500', Currency::TRY), 'date' => self::DAY, 'description' => 'Birikime']);

        $this->assertSame(['transfer'], $this->match([['HAVALE', '500.00']]));
        $this->assertSame(['transfer?', 'yeni?'], $this->match([['Market', '500.00'], ['HAVALE', '500.00']]));
        $this->record('500.00', 'Market');
        $this->assertSame(['same_day', 'transfer'], $this->match([['Market', '500.00'], ['HAVALE', '500.00']]));
    }

    public function test_sms_record_covers_one_row_within_a_day(): void
    {
        $this->record('75.00', 'MIGROS', Transaction::SOURCE_SMS);
        $this->assertSame(['sms', 'yeni'], $this->match([['MIGROS ANKARA', '75.00'], ['MIGROS ANKARA', '75.00']], '2027-02-11'));
        $this->assertSame(['yeni'], $this->match([['MIGROS', '75.00']], '2027-02-12'));
    }

    public function test_rows_added_after_the_preview_stop_the_api_import_unless_the_client_opts_out(): void
    {
        $asOf = app(ImportPreview::class)->asOf($this->bank);
        $body = ['account_id' => $this->bank->id, 'rows' => [['date' => self::DAY, 'type' => 'expense', 'amount' => '90.00', 'description' => 'Kahve', 'category_id' => $this->category->id]]];
        $this->actingAs($this->user);

        $this->postJson('/api/v1/imports', [...$body, 'as_of' => $asOf])->assertCreated();
        // İkinci sekme: aynı önizleme, aynı satır.
        $this->postJson('/api/v1/imports', [...$body, 'as_of' => $asOf])->assertConflict()->assertJsonPath('code', 'import_stale');
        $this->assertSame(1, Transaction::count());
        // Yeni önizlemeden sonra kullanıcı aynı satırı bilerek yeniden ekleyebilir; as_of göndermeyen eski istemci değişmez.
        $this->postJson('/api/v1/imports', [...$body, 'as_of' => app(ImportPreview::class)->asOf($this->bank)])->assertCreated();
        $this->postJson('/api/v1/imports', $body)->assertCreated();
        $this->assertSame(3, Transaction::count());
    }

    public function test_transfer_or_loan_payment_added_after_the_preview_stops_the_import(): void
    {
        $this->actingAs($this->user);
        $body = fn (string $amount) => ['account_id' => $this->bank->id, 'as_of' => $this->asOf, 'rows' => [
            ['date' => self::DAY, 'type' => 'expense', 'amount' => $amount, 'description' => 'HAVALE', 'category_id' => $this->category->id],
        ]];
        $this->asOf = app(ImportPreview::class)->asOf($this->bank);
        $this->paidLoan();
        $this->postJson('/api/v1/imports', $body('1200.00'))->assertConflict()->assertJsonPath('code', 'import_stale');

        $this->asOf = app(ImportPreview::class)->asOf($this->bank);
        $savings = Account::factory()->create(['user_id' => $this->user->id]);
        $this->postJson('/api/v1/transfers', ['from_account_id' => $this->bank->id, 'to_account_id' => $savings->id, 'amount' => '500', 'date' => self::DAY])->assertCreated();
        $this->postJson('/api/v1/imports', $body('500.00'))->assertConflict()->assertJsonPath('code', 'import_stale');
        $this->postJson('/api/v1/imports', $body('501.00'))->assertCreated();
        $this->postJson('/api/v1/imports', [...$body('9.00'), 'as_of' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('as_of');
    }

    public function test_split_loan_rows_match_even_when_another_record_has_the_total(): void
    {
        [$principal, $interest] = $this->paidLoan();
        $this->record('1200.00', 'Kira');
        $this->assertNotContains('yeni', $this->match([['Kira', '1200.00'], ['Anapara', $principal], ['Faiz', $interest]]));
        $this->assertNotContains('yeni', $this->match([['Kira', '1200.00'], ['Kredi taksiti', '1200.00']]));
    }

    public function test_every_imported_row_is_audited_under_its_own_id(): void
    {
        $rows = array_map(fn (int $i) => ['date' => self::DAY, 'type' => 'expense', 'amount' => sprintf('%d.00', $i), 'description' => "Satır {$i}", 'category_id' => $this->category->id], range(1, 501));
        $this->actingAs($this->user)->postJson('/api/v1/imports', ['account_id' => $this->bank->id, 'rows' => $rows])->assertCreated();

        $audited = AuditLog::where('action', 'transaction.created')->get()->mapWithKeys(fn ($a) => [$a->subject_id => $a->after['description']]);
        $this->assertCount(501, $audited);
        $this->assertEquals(Transaction::pluck('description', 'id')->all(), $audited->all());
    }
}
