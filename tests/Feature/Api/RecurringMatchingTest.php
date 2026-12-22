<?php

namespace Tests\Feature\Api;

use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\ImportDraft;
use App\Services\Import\ImportPreview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Düzenli kuralın yazdığı kayıt, bankadan başka gün ya da tutarla gelince ikinci kez yazılmaz (ADR 0053). */
class RecurringMatchingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $card;

    private Category $category;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'type' => 'credit_card', 'currency' => 'TRY',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234',
        ]);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Diğer']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Kuralı kurar ve ilk tekrarını yazdırır. */
    private function written(string $description = 'Netflix', string $amount = '199.00', string $on = '2026-03-15', string $frequency = 'monthly'): Transaction
    {
        $rule = app(SaveRecurringRule::class)->create($this->user->id, [
            'account_id' => $this->card->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => $amount,
            'description' => $description, 'frequency' => $frequency, 'interval' => 1, 'start_date' => $on,
        ]);

        return Transaction::where('recurring_rule_id', $rule->id)->orderBy('id')->firstOrFail();
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $lines  [gün, açıklama, tutar]
     * @return list<string> "recurring:199.00?", "yeni"… Soru işareti: belirsiz; tutar: kayıttaki farklı tutar.
     */
    private function match(array $lines): array
    {
        $rows = [];
        foreach ($lines as $i => [$day, $description, $amount]) {
            $rows[] = ['line' => $i + 1, 'date' => $day, 'description' => $description, 'type' => 'expense', 'amount' => $amount, 'error' => null];
        }

        return array_map(
            fn (array $r) => ($r['duplicate'] ? $r['duplicate_reason'] : 'yeni').($r['recurring'] !== null ? ':'.$r['recurring']['amount'] : '').($r['uncertain'] ? '?' : ''),
            app(ImportPreview::class)->annotate($this->card->refresh(), $rows),
        );
    }

    private function previewImport(string $csv): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id, 'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    /** @param  array<string, mixed>  $body */
    private function store(array $body, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->withHeader('Idempotency-Key', 'eslesme-'.(++$this->keys))
            ->postJson('/api/v1/imports', ['account_id' => $this->card->id, ...$body]);
    }

    private function spent(): int
    {
        return (int) Transaction::where('user_id', $this->user->id)->where('type', 'expense')->sum('amount_minor');
    }

    // --- Ekstre ---

    public function test_a_price_increase_on_the_statement_is_not_counted_twice(): void
    {
        $netflix = $this->written();
        $preview = $this->previewImport("Tarih;Açıklama;Tutar\n16.03.2026;NETFLIX.COM AMSTERDAM;-249,00\n17.03.2026;MIGROS KADIKOY;-80,00\n");

        // Varsayılan seçimle kaydeden eski istemci de gideri ikiye katlamaz.
        $rows = array_values(array_filter($preview->json('data.rows'), fn (array $r) => ! $r['duplicate']));
        $this->store(['rows' => array_map(fn (array $r) => [...array_intersect_key($r, array_flip(['date', 'type', 'amount', 'description'])), 'category_id' => $this->category->id], $rows)])->assertCreated();
        $this->assertSame(19900 + 8000, $this->spent());

        $preview->assertJsonPath('data.rows.0.duplicate_reason', 'recurring')
            ->assertJsonPath('data.rows.0.uncertain', true)
            ->assertJsonPath('data.rows.0.recurring', ['transaction_id' => $netflix->id, 'date' => '2026-03-15', 'description' => 'Netflix', 'amount' => '199.00'])
            ->assertJsonPath('data.rows.1.recurring', null);
    }

    public function test_confirmed_amount_corrects_the_record_and_its_budget_side_effects_once(): void
    {
        $netflix = $this->written();
        $this->store(['recurring_updates' => [['transaction_id' => $netflix->id, 'amount' => '249.00']]])
            ->assertCreated()->assertJsonPath('data', ['imported' => 0, 'updated' => 1]);

        $this->assertSame(24900, $this->spent());
        $netflix->refresh();
        $this->assertSame('2026-03-15', $netflix->date->toDateString());
        $this->assertSame(Transaction::SOURCE_RECURRING, $netflix->source);
        $this->assertSame(19900, RecurringRule::findOrFail($netflix->recurring_rule_id)->amount->minor);
        $this->assertTrue(AuditLog::where('action', 'transaction.updated')->where('subject_id', $netflix->id)->exists());

        // Aynı ekstre yeniden yüklenirse satır artık tutarı aynı bir tekrardır.
        $this->assertSame(['recurring'], $this->match([['2026-03-16', 'NETFLIX.COM AMSTERDAM', '249.00']]));
    }

    public function test_matching_by_name_amount_and_day(): void
    {
        $this->written();
        foreach ([
            'başka gün, aynı tutar' => [['2026-03-18', 'POS NETFLIX.COM', '199.00'], 'recurring'],
            'zam' => [['2026-03-15', 'NETFLIX.COM', '249.00'], 'recurring:199.00?'],
            'yalnız tutar aynı' => [['2026-03-16', 'IYZICO 4411', '199.00'], 'recurring?'],
            'yalnız tutar, uzak gün' => [['2026-03-19', 'IYZICO 4411', '199.00'], 'yeni'],
            'uzak gün' => [['2026-03-21', 'NETFLIX.COM', '199.00'], 'yeni'],
            'üç kattan fazla' => [['2026-03-15', 'NETFLIX.COM', '600.00'], 'yeni'],
            'başka işyeri' => [['2026-03-15', 'SPOTIFY AB', '249.00'], 'yeni'],
            'yalnız genel sözcük' => [['2026-03-15', 'FATURA ODEMESI', '249.00'], 'yeni'],
        ] as $case => [$line, $expected]) {
            $this->assertSame([$expected], $this->match([$line]), $case);
        }
    }

    public function test_split_company_names_and_generic_words(): void
    {
        $this->written('Türk Telekom internet faturası', '400.00');
        $this->assertSame(['recurring:400.00?'], $this->match([['2026-03-16', 'TURKTELEKOM A.S.', '450.00']]));
        $this->assertSame(['yeni'], $this->match([['2026-03-16', 'TURK HAVA YOLLARI', '450.00']]));
        $this->assertSame(['yeni'], $this->match([['2026-03-16', 'INTERNET ALISVERIS TRENDYOL', '450.00']]));
    }

    public function test_one_record_covers_one_line_and_the_exact_one_wins(): void
    {
        $this->written();
        $this->assertSame(['yeni', 'recurring'], $this->match([['2026-03-15', 'NETFLIX.COM', '249.00'], ['2026-03-17', 'NETFLIX.COM', '199.00']]));
        $this->assertSame(['same_day', 'yeni'], $this->match([['2026-03-15', 'NETFLIX.COM', '199.00'], ['2026-03-16', 'NETFLIX.COM', '199.00']]));
    }

    public function test_weekly_records_pair_with_the_nearest_day(): void
    {
        $this->written('Yoga stüdyosu', '100.00', '2026-03-05', 'weekly'); // 5, 12, 19 Mart
        $this->assertSame(3, Transaction::count());
        $this->assertSame(['recurring:100.00?', 'recurring:100.00?', 'recurring:100.00?'], $this->match([
            ['2026-03-06', 'YOGA STUDYOSU', '110.00'], ['2026-03-13', 'YOGA STUDYOSU', '110.00'], ['2026-03-20', 'YOGA STUDYOSU', '110.00'],
        ]));
    }

    public function test_manual_records_and_income_are_not_matched_as_recurring(): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '199.00', 'date' => '2026-03-15', 'description' => 'Netflix']);
        $this->assertSame(['yeni'], $this->match([['2026-03-16', 'NETFLIX.COM', '249.00']]));
    }

    public function test_only_own_recurring_records_of_the_same_account_can_be_corrected(): void
    {
        $netflix = $this->written();
        $manual = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '10.00', 'date' => '2026-03-15']);
        $row = ['date' => '2026-03-17', 'type' => 'expense', 'amount' => '80.00', 'description' => 'Market', 'category_id' => $this->category->id];

        // Biri geçersizse hiçbiri yazılmaz.
        $this->store(['rows' => [$row], 'recurring_updates' => [['transaction_id' => $netflix->id, 'amount' => '249.00'], ['transaction_id' => $manual->id, 'amount' => '20.00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('recurring_updates');
        $this->assertSame(19900 + 1000, $this->spent());

        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id]);
        $this->store(['account_id' => $theirs->id, 'recurring_updates' => [['transaction_id' => $netflix->id, 'amount' => '249.00']]], $other)->assertUnprocessable();
        $second = Account::factory()->create(['user_id' => $this->user->id]);
        $this->store(['account_id' => $second->id, 'recurring_updates' => [['transaction_id' => $netflix->id, 'amount' => '249.00']]])->assertUnprocessable();
        $this->store(['rows' => [], 'recurring_updates' => []])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->store(['recurring_updates' => [['transaction_id' => $netflix->id, 'amount' => '-1']]])->assertUnprocessable();
        $this->assertSame(19900, $netflix->refresh()->amount->minor);
    }

    // --- SMS ---

    private function sms(string $amount, string $merchant = 'NETFLIX.COM', string $day = '16.03.2026'): string
    {
        return "Sayin AYSE KAYA, ****1234 kartinizla {$day} {$merchant} isyerinde {$amount} TL harcama yapilmistir. Kullanilabilir limitiniz 4.900,00 TL.";
    }

    /** @param  array<string, mixed>  $item */
    private function commitSms(array $item, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->withHeader('Idempotency-Key', 'sms-'.(++$this->keys))
            ->postJson('/api/v1/sms/commit', ['items' => [['account_id' => $this->card->id, 'date' => '2026-03-16', ...$item]]]);
    }

    public function test_sms_with_a_new_price_corrects_the_record_instead_of_adding_one(): void
    {
        $netflix = $this->written();
        $this->actingAs($this->user)->postJson('/api/v1/sms/preview', ['messages' => [$this->sms('249,00'), $this->sms('80,00', 'MIGROS')]])->assertOk()
            ->assertJsonPath('data.items.0.action', 'record')
            ->assertJsonPath('data.items.0.possible_duplicate', true)
            ->assertJsonPath('data.items.0.recurring', ['transaction_id' => $netflix->id, 'date' => '2026-03-15', 'description' => 'Netflix', 'amount' => '199.00'])
            ->assertJsonPath('data.items.1.possible_duplicate', false)
            ->assertJsonPath('data.items.1.recurring', null);

        $correct = ['message' => $this->sms('249,00'), 'action' => 'correct', 'transaction_id' => $netflix->id];
        $this->commitSms($correct)->assertCreated()->assertJsonPath('data', ['recorded' => 0, 'installments' => 0, 'reversed' => 0, 'corrected' => 1]);
        $this->assertSame(24900, $this->spent());
        $this->assertSame(1, Transaction::count());

        // Aynı SMS ikinci kez kullanılamaz; ekstre de aynı ödemeyi yeniden saymaz.
        $this->commitSms($correct)->assertUnprocessable();
        $this->assertSame(['recurring'], $this->match([['2026-03-17', 'NETFLIX.COM', '249.00']]));
    }

    public function test_sms_some_days_later_with_the_same_amount_is_a_possible_duplicate(): void
    {
        $this->written();
        $this->actingAs($this->user)->postJson('/api/v1/sms/preview', ['messages' => [$this->sms('199,00', day: '19.03.2026')]])->assertOk()
            ->assertJsonPath('data.items.0.possible_duplicate', true)->assertJsonPath('data.items.0.recurring', null);
    }

    public function test_sms_cannot_correct_foreign_or_manual_records(): void
    {
        $netflix = $this->written();
        $manual = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '10.00', 'date' => '2026-03-15']);
        $this->commitSms(['message' => $this->sms('249,00'), 'action' => 'correct', 'transaction_id' => $manual->id])->assertUnprocessable()->assertJsonValidationErrors('items.0.transaction_id');
        $this->commitSms(['message' => $this->sms('249,00'), 'action' => 'correct'])->assertUnprocessable()->assertJsonValidationErrors('items.0.transaction_id');

        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id]);
        $this->commitSms(['message' => $this->sms('249,00'), 'action' => 'correct', 'transaction_id' => $netflix->id, 'account_id' => $theirs->id], $other)
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.transaction_id');
        $this->assertSame(19900 + 1000, $this->spent());
    }

    // --- Web ---

    public function test_import_page_asks_and_applies_the_choice(): void
    {
        $this->withoutVite();
        $netflix = $this->written();
        $upload = function (): string {
            $this->actingAs($this->user)->post('/import/onizleme', ['account_id' => $this->card->id,
                'file' => UploadedFile::fake()->createWithContent('e.csv', "Tarih;Açıklama;Tutar\n16.03.2026;NETFLIX.COM;-249,00\n")]);

            return ImportDraft::get($this->user->id)['token'];
        };
        $token = $upload();
        $this->actingAs($this->user)->get('/import')->assertOk()->assertSee('name="recurring[1]"', false)->assertSee(__('web.import.recurring.correct'));

        // Seçim yapılmadan hiçbir şey yazılmaz.
        $form = ['token' => $token, 'default_category' => $this->category->id];
        $this->actingAs($this->user)->post('/import/kaydet', $form)->assertSessionHasErrors('form');
        $this->assertSame(19900, $this->spent());

        $this->actingAs($this->user)->post('/import/kaydet', [...$form, 'recurring' => [1 => 'correct']])->assertRedirect(route('transactions.index'));
        $this->assertSame(24900, $this->spent());
        $this->assertSame(1, Transaction::count());

        $netflix->refresh()->update(['amount' => '199.00']);
        $token = $upload();
        $this->actingAs($this->user)->post('/import/kaydet', ['token' => $token, 'default_category' => $this->category->id, 'recurring' => [1 => 'add']])->assertRedirect(route('transactions.index'));
        $this->assertSame(19900 + 24900, $this->spent());
    }

    public function test_sms_page_asks_and_applies_the_choice(): void
    {
        $this->withoutVite();
        $netflix = $this->written();
        $this->actingAs($this->user)->post('/sms/oku', ['text' => $this->sms('249,00')])->assertOk()
            ->assertSee('name="sms[0][transaction_id]"', false)->assertSee(__('sms.items.recurring.correct'));

        $row = ['message' => $this->sms('249,00'), 'include' => '1', 'transaction_id' => (string) $netflix->id, 'type' => 'expense', 'amount_index' => '0', 'amount' => '',
            'account_id' => (string) $this->card->id, 'category_id' => '', 'date' => '2026-03-16', 'description' => ''];
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$row]])->assertUnprocessable();
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [[...$row, 'action' => 'skip']]])->assertUnprocessable();
        $this->assertSame(19900, $this->spent());

        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [[...$row, 'action' => 'correct']]])->assertRedirect(route('transactions.index'));
        $this->assertSame(24900, $this->spent());
        $this->assertSame(1, Transaction::count());
    }

    public function test_privacy_mode_hides_the_recorded_amount(): void
    {
        $this->withoutVite();
        $this->written();
        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->post('/sms/oku', ['text' => $this->sms('249,00')])->assertOk()->getContent();
        $this->assertStringNotContainsString('199,00', $html);
        $this->assertStringNotContainsString('249,00', $html);
    }
}
