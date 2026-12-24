<?php

namespace Tests\Feature\Api;

use App\Actions\Import\ImportTransactions;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\ImportTemplate;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Import\StatementParser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Otomatik giriş denetiminin bulguları (Paket 2): ekstre içe aktarma,
 * şablonlar, düzenli ödeme tespiti ve SMS iptali.
 */
class AutoEntryTest extends TestCase
{
    use RefreshDatabase;

    private const PURCHASE = 'Sayin AYSE KAYA, ****1234 kartinizla 19.03.2026 MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapilmistir.';

    private const REVERSAL = '20.03.2026 tarihli MIGROS KADIKOY isyerindeki 1.234,56 TL tutarli harcamaniz iptal edilmistir. Kart ****1234';

    private User $user;

    private Account $bank;

    private Account $card;

    private Category $category;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');

        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '10000']);
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234',
        ]);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $extra */
    private function preview(string $csv, ?Account $account = null, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => ($account ?? $this->bank)->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function commitSms(array $items): TestResponse
    {
        return $this->actingAs($this->user)
            ->withHeader('Idempotency-Key', 'sms-'.(++$this->keys))
            ->postJson('/api/v1/sms/commit', ['items' => $items]);
    }

    /** @return array<string, mixed> */
    private function smsItem(string $message, array $overrides = []): array
    {
        return [
            'message' => $message, 'action' => 'record', 'account_id' => $this->card->id,
            'category_id' => $this->category->id, 'date' => '2026-03-19', 'type' => 'expense', ...$overrides,
        ];
    }

    // --- A1: transfer de ekstrede satırdır ---

    public function test_statement_rows_matching_own_transfers_are_duplicates(): void
    {
        $savings = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Birikim']);
        Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $savings->id, 'amount' => Money::of('500', Currency::TRY), 'date' => '2026-03-10']);
        Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $savings->id, 'to_account_id' => $this->bank->id, 'amount' => Money::of('200', Currency::TRY), 'date' => '2026-03-12']);

        $rows = $this->preview("Tarih;Açıklama;Tutar\n10.03.2026;BIRIKIME VIRMAN;-500,00\n12.03.2026;VIRMAN GELEN;200,00\n13.03.2026;MARKET;-500,00\n")
            ->assertOk()->json('data.rows');

        $this->assertSame([true, true, false], array_column($rows, 'duplicate'));
        $this->assertSame(['transfer', 'transfer', null], array_column($rows, 'duplicate_reason'));
    }

    // --- A2: şablonun yönü hesap türüne bağlı ---

    public function test_template_learned_on_a_card_does_not_invert_a_bank_statement(): void
    {
        $headers = ['Tarih', 'Açıklama', 'Tutar'];
        $this->actingAs($this->user)->postJson('/api/v1/imports', [
            'account_id' => $this->card->id,
            'rows' => [['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10.00', 'description' => 'Kahve', 'category_id' => $this->category->id]],
            'template' => ['headers' => $headers, 'mapping' => ['date_column' => 0, 'description_column' => 1, 'amount_column' => 2, 'invert' => true]],
        ])->assertCreated();

        $csv = "Tarih;Açıklama;Tutar\n01.03.2026;MARKET;-45,00\n";
        $this->preview($csv, $this->bank)->assertOk()
            ->assertJsonPath('data.mapping.invert', false)
            ->assertJsonPath('data.rows.0.type', 'expense');
        $this->preview($csv, $this->card)->assertOk()->assertJsonPath('data.mapping.invert', true);
    }

    // --- A3: taksitler düzenli ödeme önerisi değildir ---

    public function test_installments_are_not_suggested_as_recurring_payments(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'amount' => '1200.00', 'installment_count' => 6, 'purchase_date' => '2025-12-05', 'description' => 'Telefon',
        ])->assertCreated();
        $this->assertGreaterThanOrEqual(3, Transaction::whereNotNull('installment_plan_id')->count());

        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->assertOk()->assertJsonCount(0, 'data');
    }

    // --- A4: ayraç örnekteki satır sayısıyla karşılaştırılır ---

    public function test_semicolon_file_with_commas_in_descriptions_is_read_correctly(): void
    {
        $csv = "Tarih;Açıklama;Tutar\n";
        for ($i = 1; $i <= 50; $i++) {
            $csv .= sprintf("%02d.03.2026;Market, Kadıköy, İstanbul;-%d,50\n", 1 + $i % 28, $i);
        }

        $rows = $this->preview($csv)->assertOk()->json('data.rows');

        $this->assertCount(50, $rows);
        $this->assertSame([], array_values(array_filter(array_column($rows, 'error'))));
        $this->assertSame('Market, Kadıköy, İstanbul', $rows[0]['description']);
    }

    // --- A5: eksinin bütün yazılışları ---

    public function test_every_way_of_writing_a_negative_amount_is_understood(): void
    {
        $parser = app(StatementParser::class);

        foreach (['−45,90', '– 45,90', 'TL -45,90', '-TL 45,90', '45,90 TL-', '45,90- TL', '(45,90 TL)', '₺-45,90'] as $text) {
            $this->assertSame(-4590, $parser->parseAmount($text), $text);
        }
        foreach (['45,90', 'TL 45,90', '+45,90', '45,90 TL'] as $text) {
            $this->assertSame(4590, $parser->parseAmount($text), $text);
        }
    }

    // --- A6: iptal, önizlemede gösterilen harcamayı geri alır ---

    public function test_reversal_targets_the_purchase_the_user_confirmed(): void
    {
        $this->commitSms([$this->smsItem(self::PURCHASE)])->assertCreated();
        $older = Transaction::sole();
        // Aynı tutarda daha yeni bir harcama elle girilmiş; eşleştirme onu seçerdi.
        $newer = Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-20',
        ]);

        $this->commitSms([$this->smsItem(self::REVERSAL, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null, 'reversal_of' => $older->id])])
            ->assertCreated()->assertJsonPath('data.reversed', 1);

        $this->assertSame([-123456], $older->reversals()->get()->map(fn (Transaction $t) => $t->amount->minor)->all());
        $this->assertFalse($newer->reversals()->exists());
    }

    public function test_reversal_target_must_be_a_matching_purchase_of_the_user(): void
    {
        $foreign = Transaction::factory()->create(['type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-19']);
        $other = Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '99.00', 'date' => '2026-03-19',
        ]);

        foreach ([$foreign->id, $other->id] as $id) {
            $this->commitSms([$this->smsItem(self::REVERSAL, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null, 'reversal_of' => $id])])
                ->assertUnprocessable();
        }
        $this->assertModelExists($foreign);
        $this->assertModelExists($other);
    }

    // --- A7: başlıksız CSV ---

    public function test_headerless_file_keeps_its_first_row_and_is_not_learned_as_a_template(): void
    {
        $csv = "01.03.2026;MIGROS KADIKOY;-45,90\n02.03.2026;MAAS;15000,00\n";

        $preview = $this->preview($csv)->assertOk();
        $rows = $preview->json('data.rows');
        $this->assertCount(2, $rows);
        $this->assertSame(['2026-03-01', 'expense', '45.90'], [$rows[0]['date'], $rows[0]['type'], $rows[0]['amount']]);
        $this->assertNull($rows[0]['error']);

        // Ön yüz önizlemedeki başlıkları geri yollar; kişisel veri şablon olarak saklanmaz.
        $this->actingAs($this->user)->postJson('/api/v1/imports', [
            'account_id' => $this->bank->id,
            'rows' => [['date' => '2026-03-01', 'type' => 'expense', 'amount' => '45.90', 'description' => 'MIGROS', 'category_id' => $this->category->id]],
            'template' => ['headers' => $preview->json('data.headers'), 'mapping' => $preview->json('data.mapping')],
        ])->assertCreated();
        $this->actingAs($this->user)->postJson('/api/v1/imports', [
            'account_id' => $this->bank->id,
            'rows' => [['date' => '2026-03-02', 'type' => 'expense', 'amount' => '45.90', 'description' => 'MIGROS', 'category_id' => $this->category->id]],
            'template' => ['headers' => ['01.03.2026', 'MIGROS KADIKOY', '-45,90'], 'mapping' => ['date_column' => 0, 'description_column' => 1, 'amount_column' => 2]],
        ], ['Idempotency-Key' => 'tmpl-2'])->assertCreated();

        $this->assertSame(0, ImportTemplate::count());
    }

    // --- A8: önce aynı gün, sonra ±1 gün ---

    public function test_same_day_matches_are_settled_before_one_day_matches(): void
    {
        // SMS'le girilmiş tek kahve 11 Mart'ta. Ekstrede iki kahve: 10 ve 11 Mart.
        // 10 Mart satırı ±1 günle SMS kaydını alırsa 11 Mart satırı yeni sanılır.
        $this->commitSms([$this->smsItem('****1234 kartinizla 11.03.2026 KAHVECI isyerinde 50,00 TL harcama yapilmistir.', ['date' => '2026-03-11'])])->assertCreated();
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '50', 'date' => '2026-03-09',
        ]);

        $rows = $this->preview("Tarih;Açıklama;Tutar\n10.03.2026;KAHVECI;50,00\n11.03.2026;KAHVECI;50,00\n", $this->card, ['invert' => true])
            ->assertOk()->json('data.rows');

        $this->assertSame([false, true], array_column($rows, 'duplicate'));
        $this->assertSame([null, 'same_day'], array_column($rows, 'duplicate_reason'));
    }

    // --- A9 / A10: toplu içe aktarma ---

    public function test_bulk_import_writes_audit_rows_and_one_alert_per_budget(): void
    {
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'amount' => '100', 'month' => '2026-03-01']);
        $rows = [];
        for ($i = 0; $i < 30; $i++) {
            $rows[] = ['date' => '2026-03-'.sprintf('%02d', 1 + $i % 19), 'type' => 'expense', 'amount' => '5.00', 'description' => "Kahve {$i}", 'category_id' => $this->category->id];
        }

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        app(ImportTransactions::class)->handle($this->user->id, $this->bank->id, $rows);

        $this->assertSame(30, Transaction::where('source', Transaction::SOURCE_IMPORT)->count());
        $this->assertSame(30, AuditLog::where('action', 'transaction.created')->count());
        $audit = AuditLog::where('action', 'transaction.created')->first();
        $this->assertSame(Transaction::min('id'), $audit->subject_id);
        $this->assertSame('500', (string) $audit->after['amount_minor']);
        // 150 TL harcama, 100 TL bütçe: tek içe aktarma tek bildirim (en yüksek eşik).
        $this->assertSame([80 => 'skipped', 100 => 'sent'], BudgetAlert::orderBy('threshold')->pluck('status', 'threshold')->all());
        $this->assertLessThan(60, $queries, 'Satır başına bütçe/denetim/hesap sorgusu olmamalı.');
    }

    public function test_bulk_import_still_rejects_foreign_categories_and_archived_accounts(): void
    {
        $foreign = Category::factory()->create();
        $row = ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '5.00', 'description' => 'x'];

        try {
            app(ImportTransactions::class)->handle($this->user->id, $this->bank->id, [[...$row, 'category_id' => $foreign->id]]);
            $this->fail('Başkasının kategorisi kabul edildi.');
        } catch (ValidationException) {
        }

        $this->bank->update(['archived_at' => now()]);
        try {
            app(ImportTransactions::class)->handle($this->user->id, $this->bank->id, [[...$row, 'category_id' => $this->category->id]]);
            $this->fail('Arşivlenmiş hesaba içe aktarıldı.');
        } catch (ValidationException) {
        }

        $this->assertSame(0, Transaction::count());
    }

    // --- A11: taksitli alışverişin iptali ---

    public function test_reversal_of_an_installment_purchase_points_to_the_plan(): void
    {
        $plan = $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'amount' => '1234.56', 'installment_count' => 3, 'purchase_date' => '2026-03-19', 'description' => 'MIGROS',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->user)->postJson('/api/v1/sms/preview', ['messages' => [self::REVERSAL]])->assertOk()
            ->assertJsonPath('data.items.0.status', 'ignored')
            ->assertJsonPath('data.items.0.reason', 'reversal_installment')
            ->assertJsonPath('data.items.0.installment_plan_id', $plan);
    }

    // --- Güvenlik turu: mutasyonların kaçtığı korumalar ---

    public function test_bulk_import_rejects_another_users_account_and_invalid_rows(): void
    {
        $stranger = User::factory()->create(['currency' => 'TRY']);
        $foreignAccount = Account::factory()->create(['user_id' => $stranger->id]);
        $row = ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '5.00', 'description' => 'x', 'category_id' => $this->category->id];

        $attempts = [
            'başkasının hesabı' => [$foreignAccount->id, $row],
            'sıfır tutar' => [$this->bank->id, [...$row, 'amount' => '0']],
            'eksi tutar' => [$this->bank->id, [...$row, 'amount' => '-5.00']],
            'geçersiz tür' => [$this->bank->id, [...$row, 'type' => 'transfer']],
        ];
        foreach ($attempts as $name => [$accountId, $bad]) {
            try {
                app(ImportTransactions::class)->handle($this->user->id, $accountId, [$bad]);
                $this->fail("Kabul edildi: {$name}");
            } catch (ValidationException) {
            }
        }

        $this->assertSame(0, Transaction::count());
    }

    public function test_transfers_between_other_accounts_do_not_hide_statement_rows(): void
    {
        $savings = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Birikim']);
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Nakit']);
        Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $savings->id, 'to_account_id' => $cash->id, 'amount' => Money::of('500', Currency::TRY), 'date' => '2026-03-10']);

        $rows = $this->preview("Tarih;Açıklama;Tutar\n10.03.2026;MARKET;-500,00\n10.03.2026;IADE;500,00\n")
            ->assertOk()->json('data.rows');

        $this->assertSame([false, false], array_column($rows, 'duplicate'));
    }

    public function test_reversal_target_cannot_be_an_installment(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'amount' => '2469.12', 'installment_count' => 2, 'purchase_date' => '2026-03-19', 'description' => 'MIGROS',
        ])->assertCreated();
        $installment = Transaction::whereNotNull('installment_plan_id')->orderBy('id')->firstOrFail();
        // Tutar ve tarih iptale uysun: yalnızca "taksit" olması onu dışarıda bırakmalı.
        DB::table('transactions')->where('id', $installment->id)->update(['amount_minor' => 123456, 'date' => '2026-03-19']);

        $this->commitSms([$this->smsItem(self::REVERSAL, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null, 'reversal_of' => $installment->id])])
            ->assertUnprocessable();
        $this->assertModelExists($installment);
    }

    public function test_reversal_of_is_only_accepted_on_reversals(): void
    {
        $this->commitSms([$this->smsItem(self::PURCHASE, ['reversal_of' => 1])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.reversal_of');
        $this->commitSms([$this->smsItem(self::REVERSAL, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null, 'reversal_of' => 'abc'])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.reversal_of');
        $this->assertSame(0, Transaction::count());
    }

    public function test_reversal_points_only_to_an_active_plan_with_the_same_total(): void
    {
        $create = fn (string $amount) => $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'amount' => $amount, 'installment_count' => 3, 'purchase_date' => '2026-03-19', 'description' => 'MIGROS',
        ])->assertCreated()->json('data.id');

        $cancelled = $create('1234.56');
        $this->actingAs($this->user)->postJson("/api/v1/installment-plans/{$cancelled}/cancel")->assertSuccessful();
        $create('999.99');

        $this->actingAs($this->user)->postJson('/api/v1/sms/preview', ['messages' => [self::REVERSAL]])->assertOk()
            ->assertJsonPath('data.items.0.reason', 'reversal_unmatched')
            ->assertJsonPath('data.items.0.installment_plan_id', null);
    }
}
