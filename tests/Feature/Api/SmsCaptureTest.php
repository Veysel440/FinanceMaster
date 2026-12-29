<?php

namespace Tests\Feature\Api;

use App\Actions\Sms\CommitSms;
use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Sms\SmsText;
use App\Services\Users\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * SMS ile kayıt (ADR 0021): önizleme, kayıt, tekrar koruması, iptal, taksit,
 * kalıp öğrenme ve güvenlik. Bütün SMS'ler uydurmadır.
 */
class SmsCaptureTest extends TestCase
{
    use RefreshDatabase;

    private const PURCHASE = 'Sayin AYSE KAYA, ****1234 kartinizla 19.03.2026 MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapilmistir. Kullanilabilir limitiniz 4.900,00 TL.';

    private const OTP = 'MIGROS alisverisiniz icin dogrulama kodunuz: 482913. Kimseyle paylasmayin.';

    private User $user;

    private Account $card;

    private Account $bank;

    private Category $category;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');

        $this->user = User::factory()->create();
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234',
        ]);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'card_last_four' => '9876']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Diğer']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  list<string>  $messages */
    private function preview(array $messages, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/v1/sms/preview', ['messages' => $messages]);
    }

    /** @param  list<array<string, mixed>>  $items */
    private function commit(array $items, ?User $as = null, ?string $key = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)
            ->withHeader('Idempotency-Key', $key ?? 'sms-'.(++$this->keys))
            ->postJson('/api/v1/sms/commit', ['items' => $items]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function item(string $message = self::PURCHASE, array $overrides = []): array
    {
        return [
            'message' => $message,
            'action' => 'record',
            'account_id' => $this->card->id,
            'category_id' => $this->category->id,
            'date' => '2026-03-19',
            ...$overrides,
        ];
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/sms/preview', ['messages' => [self::PURCHASE]])->assertUnauthorized();
        $this->postJson('/api/v1/sms/commit', ['items' => []])->assertUnauthorized();
        $this->getJson('/api/v1/sms-patterns')->assertUnauthorized();
    }

    public function test_preview_reads_a_purchase_and_matches_the_card(): void
    {
        $this->preview([self::PURCHASE])->assertOk()
            ->assertJsonPath('data.items.0.status', 'ready')
            ->assertJsonPath('data.items.0.class', 'purchase')
            ->assertJsonPath('data.items.0.action', 'record')
            ->assertJsonPath('data.items.0.type', 'expense')
            ->assertJsonPath('data.items.0.amount', '1234.56')
            ->assertJsonPath('data.items.0.currency', 'TRY')
            ->assertJsonPath('data.items.0.account_id', $this->card->id)
            ->assertJsonPath('data.items.0.account_match', 'card')
            ->assertJsonPath('data.items.0.card_last_four', '1234')
            ->assertJsonPath('data.items.0.description', 'MIGROS KADIKOY')
            ->assertJsonPath('data.items.0.date', '2026-03-19')
            ->assertJsonPath('data.items.0.date_guessed', false)
            ->assertJsonPath('data.items.0.category_id', $this->category->id)
            ->assertJsonPath('data.items.0.category_source', 'fallback')
            ->assertJsonPath('data.items.0.amounts.1.excluded', true)
            ->assertJsonPath('data.items.0.possible_duplicate', false);

        // Önizleme hiçbir şey yazmaz.
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, SmsReceipt::count());
        $this->assertSame(0, SmsPattern::count());
    }

    public function test_otp_is_rejected_and_nothing_of_it_is_returned(): void
    {
        $response = $this->preview([self::OTP])->assertOk()
            ->assertJsonPath('data.items.0.status', 'rejected')
            ->assertJsonPath('data.items.0.reason', 'otp')
            ->assertJsonPath('data.items.0.amounts', [])
            ->assertJsonPath('data.items.0.merchants', [])
            ->assertJsonPath('data.items.0.description', null);

        $this->assertStringNotContainsString('482913', $response->getContent());
        $this->assertStringNotContainsString('MIGROS', $response->getContent());

        $this->commit([$this->item(self::OTP)])->assertUnprocessable()->assertJsonValidationErrors('items.0.message');
        $this->assertSame(0, Transaction::count());
    }

    public function test_card_payments_cash_withdrawals_declines_and_info_are_ignored(): void
    {
        $this->preview([
            '1.500,00 TL kredi karti odemeniz alinmistir.',
            "20.03.2026 10:15 ATM'den 500 TL nakit cekim yapilmistir.",
            '****1234 kartinizla 50 TL tutarindaki isleminiz yetersiz limit nedeniyle gerceklestirilemedi.',
            'Ekstreniz kesilmistir. Donem borcu: 3.000 TL, son odeme tarihi 25.03.2026.',
        ])->assertOk()
            ->assertJsonPath('data.items.0.reason', 'card_payment')
            ->assertJsonPath('data.items.1.reason', 'cash_withdrawal')
            ->assertJsonPath('data.items.2.reason', 'declined')
            ->assertJsonPath('data.items.3.reason', 'info')
            ->assertJsonPath('data.items.0.status', 'ignored')
            ->assertJsonPath('data.items.3.status', 'ignored');

        $this->commit([$this->item('1.500,00 TL kredi karti odemeniz alinmistir.', ['account_id' => $this->bank->id])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.message');
    }

    public function test_commit_records_with_sms_source_receipt_and_learned_pattern(): void
    {
        $this->commit([$this->item(self::PURCHASE, ['description' => 'MIGROS KADIKOY'])])
            ->assertCreated()->assertJsonPath('data.recorded', 1);

        $transaction = Transaction::sole();
        $this->assertSame(Transaction::SOURCE_SMS, $transaction->source);
        $this->assertSame('expense', $transaction->type);
        $this->assertSame('1234.56', $transaction->amount->toDecimal());
        $this->assertSame($this->card->id, $transaction->account_id);
        $this->assertSame('2026-03-19', $transaction->date->toDateString());

        $receipt = SmsReceipt::sole();
        $this->assertSame($transaction->id, $receipt->transaction_id);
        $this->assertSame(1, SmsPattern::count());
    }

    public function test_same_sms_cannot_be_recorded_twice(): void
    {
        $this->commit([$this->item()])->assertCreated();

        $this->preview([self::PURCHASE])->assertOk()
            ->assertJsonPath('data.items.0.status', 'duplicate')
            ->assertJsonPath('data.items.0.reason', 'recorded');
        // Boşluk ve satır sonu farkı aynı SMS'tir.
        $this->preview([str_replace(' ', "  \n", self::PURCHASE)])->assertJsonPath('data.items.0.reason', 'recorded');

        $this->commit([$this->item()])->assertUnprocessable()->assertJsonValidationErrors('items.0.message');
        $this->assertSame(1, Transaction::count());
    }

    public function test_same_format_sms_twice_in_one_list_share_one_pattern(): void
    {
        $second = str_replace(['MIGROS KADIKOY', '1.234,56'], ['A101 MODA', '45,90'], self::PURCHASE);

        $this->commit([$this->item(), $this->item($second)])->assertCreated()->assertJsonPath('data.recorded', 2);

        $this->assertSame(2, SmsReceipt::where('user_id', $this->user->id)->count());
        $pattern = SmsPattern::where('user_id', $this->user->id)->sole();
        $this->assertSame(2, $pattern->uses);
        $this->assertEqualsCanonicalizing(['MIGROS KADIKOY', 'A101 MODA'], Transaction::where('user_id', $this->user->id)->pluck('description')->all());
    }

    public function test_same_sms_twice_in_one_list(): void
    {
        $this->preview([self::PURCHASE, self::PURCHASE])->assertOk()
            ->assertJsonPath('data.items.0.status', 'ready')
            ->assertJsonPath('data.items.1.status', 'duplicate')
            ->assertJsonPath('data.items.1.reason', 'batch');

        $this->commit([$this->item(), $this->item()])->assertUnprocessable();
        $this->assertSame(0, Transaction::count());
    }

    public function test_receipt_digest_is_a_per_user_hmac_not_a_plain_hash(): void
    {
        $other = User::factory()->create();
        $otherCard = Account::factory()->create(['user_id' => $other->id, 'card_last_four' => '1234']);
        $otherCategory = Category::factory()->create(['user_id' => $other->id]);

        $this->commit([$this->item()])->assertCreated();
        $this->commit([$this->item(self::PURCHASE, ['account_id' => $otherCard->id, 'category_id' => $otherCategory->id])], $other)->assertCreated();

        [$a, $b] = SmsReceipt::orderBy('id')->pluck('digest')->all();
        $this->assertNotSame($a, $b, 'İki kullanıcının izi karşılaştırılabilir olmamalı.');
        $this->assertNotSame(hash('sha256', SmsText::normalize(self::PURCHASE)), $a);
        $this->assertNotSame(hash('sha256', self::PURCHASE), $a);
    }

    public function test_sms_text_is_not_stored_in_receipts_or_patterns(): void
    {
        $this->commit([$this->item()])->assertCreated();

        // Rastgele parmak izinde ve kayıt numaralarında "1234" tesadüfen geçebilir: biçimleri doğrulanır, metin kalanda aranır.
        $rows = [
            ...DB::table('sms_receipts')->get()->map(fn ($row) => [(array) $row, 'digest']),
            ...DB::table('sms_patterns')->get()->map(fn ($row) => [(array) $row, 'fingerprint']),
        ];
        $this->assertCount(2, $rows);
        foreach ($rows as [$row, $hash]) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $row[$hash]);
            unset($row[$hash], $row['id'], $row['user_id'], $row['transaction_id'], $row['installment_plan_id']);
            foreach (['AYSE', 'MIGROS', '1234', '1.234,56', '4.900'] as $piece) {
                $this->assertStringNotContainsString($piece, (string) json_encode($row));
            }
        }
    }

    public function test_commit_requires_an_idempotency_key_and_replays_safely(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/sms/commit', ['items' => [$this->item()]])
            ->assertStatus(428)->assertJsonPath('code', 'idempotency_key_required');

        $this->commit([$this->item()], key: 'ayni-anahtar')->assertCreated();
        $this->commit([$this->item()], key: 'ayni-anahtar')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Transaction::count());
    }

    public function test_cannot_use_another_users_account_or_category(): void
    {
        $other = User::factory()->create();
        $theirAccount = Account::factory()->create(['user_id' => $other->id]);
        $theirCategory = Category::factory()->create(['user_id' => $other->id]);

        $this->commit([$this->item(self::PURCHASE, ['account_id' => $theirAccount->id])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.account_id');
        $this->commit([$this->item(self::PURCHASE, ['category_id' => $theirCategory->id])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.category_id');
        $this->assertSame(0, Transaction::count());

        // İkinci katman: istek kuralı atlansa da eylem yalnızca kullanıcının etkin hesaplarını kullanır.
        try {
            app(CommitSms::class)->handle($this->user->id, [$this->item(self::PURCHASE, ['account_id' => $theirAccount->id])]);
            $this->fail('Başka kullanıcının hesabı kabul edildi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.account_id', $e->errors());
        }
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, SmsReceipt::count());

        // Başka kullanıcının kartıyla aynı son dört hane: önizleme yalnızca kendi hesaplarına bakar.
        $theirAccount->update(['card_last_four' => '5555']);
        $this->preview(['****5555 kartinizla BIM 10 TL harcama'])->assertJsonPath('data.items.0.account_match', null);
    }

    public function test_foreign_currency_needs_an_amount_in_the_account_currency(): void
    {
        $sms = 'Kartinizla NETFLIX.COM isyerinde 12,99 USD harcama yapildi. Kart ****1234';

        $this->preview([$sms])->assertOk()
            ->assertJsonPath('data.items.0.status', 'needs_input')
            ->assertJsonPath('data.items.0.missing', ['currency'])
            ->assertJsonPath('data.items.0.currency', 'USD');

        $this->commit([$this->item($sms, ['date' => '2026-03-20'])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.amount');
        $this->commit([$this->item($sms, ['date' => '2026-03-20', 'amount' => '431.20'])])->assertCreated();

        $this->assertSame('431.20', Transaction::sole()->amount->toDecimal());
        $this->assertSame('TRY', Transaction::sole()->currency);
    }

    public function test_possible_duplicate_within_one_day(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-18',
        ]);

        $this->preview([self::PURCHASE])->assertJsonPath('data.items.0.possible_duplicate', true);
    }

    public function test_reversal_keeps_the_purchase_and_writes_a_linked_negative_expense(): void
    {
        $this->commit([$this->item()])->assertCreated();
        $reversal = '20.03.2026 tarihli MIGROS KADIKOY isyerindeki 1.234,56 TL tutarli harcamaniz iptal edilmistir. Kart ****1234';

        $this->preview([$reversal])->assertOk()
            ->assertJsonPath('data.items.0.status', 'ready')
            ->assertJsonPath('data.items.0.action', 'reverse')
            ->assertJsonPath('data.items.0.reversal_of.amount', '1234.56');

        // Bir iptal SMS'i harcama olarak kaydedilemez, harcama SMS'i iptal için kullanılamaz.
        $this->commit([$this->item($reversal, ['date' => '2026-03-20'])])->assertUnprocessable()->assertJsonValidationErrors('items.0.action');
        $this->commit([$this->item(self::PURCHASE, ['action' => 'reverse'])])->assertUnprocessable();

        $this->commit([$this->item($reversal, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null])])
            ->assertCreated()->assertJsonPath('data.reversed', 1);
        [$purchase, $written] = Transaction::orderBy('id')->get()->all();
        $this->assertSame([123456, '2026-03-19'], [$purchase->amount->minor, $purchase->date->toDateString()]);
        $this->assertSame([-123456, '2026-03-20', $purchase->id, 'expense', 'sms'], [$written->amount->minor, $written->date->toDateString(), $written->reverses_transaction_id, $written->type, $written->source]);
        $this->assertSame('0.00', $this->getJson("/api/v1/accounts/{$this->card->id}")->json('data.balance'));

        // İki SMS'in de izi durur: ne iptal ne harcama ikinci kez işlenir (yeni istek anahtarıyla da).
        $this->assertSame([$purchase->id, $written->id], SmsReceipt::orderBy('id')->pluck('transaction_id')->all());
        $this->preview([$reversal, self::PURCHASE])->assertJsonPath('data.items.0.reason', 'recorded')->assertJsonPath('data.items.1.reason', 'recorded');
        $this->commit([$this->item($reversal, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null])])->assertUnprocessable();
        $this->commit([$this->item()])->assertUnprocessable();
        // Aynı harcamanın başka metinli ikinci iptali de eşleşmez.
        $this->preview(['21.03.2026 '.$reversal])->assertJsonPath('data.items.0.reason', 'reversal_unmatched');
        $this->assertSame(2, Transaction::count());
    }

    public function test_purchase_and_its_reversal_in_one_list_cancel_out(): void
    {
        $reversal = '20.03.2026 tarihli MIGROS KADIKOY isyerindeki 1.234,56 TL tutarli harcamaniz iptal edilmistir. Kart ****1234';

        $this->commit([
            $this->item(),
            $this->item($reversal, ['action' => 'reverse', 'date' => '2026-03-20', 'category_id' => null]),
        ])->assertCreated()->assertJsonPath('data.recorded', 1)->assertJsonPath('data.reversed', 1);

        $this->assertSame([2, 0], [Transaction::count(), (int) Transaction::sum('amount_minor')]);
        $this->assertSame(2, SmsReceipt::where('user_id', $this->user->id)->whereNotNull('transaction_id')->count());
    }

    public function test_reversal_without_a_matching_purchase_is_ignored(): void
    {
        $this->preview(['MIGROS isyerindeki 99,00 TL harcamaniz iptal edilmistir.'])
            ->assertJsonPath('data.items.0.status', 'ignored')
            ->assertJsonPath('data.items.0.reason', 'reversal_unmatched');
    }

    public function test_installment_sms_opens_a_plan_on_a_credit_card_only(): void
    {
        $sms = 'Kartinizla MEDIA MARKT isyerinde 3.600,00 TL tutarinda 3 taksitli harcama yapilmistir. Kart: ****1234';

        $this->preview([$sms])->assertJsonPath('data.items.0.action', 'installment')
            ->assertJsonPath('data.items.0.installment_count', 3);

        $this->commit([$this->item($sms, ['action' => 'installment', 'account_id' => $this->bank->id, 'date' => '2026-03-20'])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.account_id');

        $this->commit([$this->item($sms, ['action' => 'installment', 'date' => '2026-03-20'])])
            ->assertCreated()->assertJsonPath('data.installments', 1);

        $plan = InstallmentPlan::sole();
        $this->assertSame(3, $plan->installment_count);
        $this->assertSame('3600.00', $plan->total->toDecimal());
        $this->assertSame($plan->id, SmsReceipt::sole()->installment_plan_id);
    }

    public function test_commit_is_all_or_nothing(): void
    {
        $second = 'Kartinizla BIM isyerinde 45,90 TL harcama yapildi.';

        $this->commit([$this->item(), $this->item($second, ['date' => '2026-03-25'])])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.date');
        $this->commit([$this->item(), $this->item(self::OTP)])->assertUnprocessable();

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, SmsReceipt::count());
        $this->assertSame(0, SmsPattern::count());
    }

    public function test_learned_pattern_reads_the_next_sms_of_the_same_bank(): void
    {
        // İki aday grup: tahmin alıcının adını seçer, kullanıcı açıklamayı ("KIRA") ister.
        $first = 'Hesabinizdan 18.03.2026 tarihinde ALICI: AYSE KAYA ACIKLAMA: KIRA 2.500,00 TL giden EFT yapilmistir.';
        $preview = $this->preview([$first])->assertOk()->json('data.items.0');
        $this->assertSame('AYSE KAYA', $preview['description']);
        $this->assertSame([['index' => 0, 'text' => 'AYSE KAYA'], ['index' => 1, 'text' => 'KIRA']], $preview['merchants']);
        $this->assertFalse($preview['from_pattern']);

        $this->commit([$this->item($first, ['account_id' => $this->bank->id, 'date' => '2026-03-18', 'merchant_group' => 1, 'description' => 'KIRA'])])->assertCreated();

        // Aynı bankanın sonraki SMS'i: öğrenilen grup seçilir.
        $next = 'Hesabinizdan 19.03.2026 tarihinde ALICI: MEHMET DEMIR ACIKLAMA: AIDAT 750,00 TL giden EFT yapilmistir.';
        $this->preview([$next])->assertOk()
            ->assertJsonPath('data.items.0.from_pattern', true)
            ->assertJsonPath('data.items.0.confidence.merchant', 1)
            ->assertJsonPath('data.items.0.description', 'AIDAT')
            ->assertJsonPath('data.items.0.amount', '750.00');

        // Başka biçimdeki SMS kalıptan etkilenmez.
        $this->preview([self::PURCHASE])->assertJsonPath('data.items.0.from_pattern', false);
    }

    public function test_patterns_are_listed_and_deleted_per_user(): void
    {
        $this->commit([$this->item()])->assertCreated();
        $pattern = SmsPattern::sole();
        $other = User::factory()->create();

        $this->actingAs($other)->getJson('/api/v1/sms-patterns')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->deleteJson("/api/v1/sms-patterns/{$pattern->id}")->assertNotFound();

        $this->actingAs($this->user)->getJson('/api/v1/sms-patterns')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.class', 'purchase')->assertJsonPath('data.0.uses', 1);
        $this->actingAs($this->user)->deleteJson("/api/v1/sms-patterns/{$pattern->id}")->assertNoContent();
        $this->assertSame(0, SmsPattern::count());
    }

    public function test_pattern_limit_evicts_the_least_recently_used(): void
    {
        for ($i = 0; $i < SmsPattern::MAX_PER_USER; $i++) {
            $pattern = new SmsPattern(['class' => 'purchase', 'roles' => ['merchant' => 0, 'amount' => 0]]);
            $pattern->forceFill(['user_id' => $this->user->id, 'fingerprint' => str_pad((string) $i, 64, '0', STR_PAD_LEFT), 'uses' => 1, 'last_used_at' => now()->subDays(60 - $i)])->save();
        }
        $oldest = SmsPattern::where('user_id', $this->user->id)->orderBy('last_used_at')->first();

        $this->commit([$this->item()])->assertCreated();

        $this->assertSame(SmsPattern::MAX_PER_USER, SmsPattern::where('user_id', $this->user->id)->count());
        $this->assertNull(SmsPattern::find($oldest->id));
    }

    public function test_request_limits(): void
    {
        $this->preview(array_fill(0, 51, 'x'))->assertUnprocessable()->assertJsonValidationErrors('messages');
        $this->preview([str_repeat('a', SmsText::MAX_LENGTH + 1)])->assertUnprocessable()->assertJsonValidationErrors('messages.0');
        $this->commit([$this->item(self::PURCHASE, ['description' => "MIGROS\x1B"])])->assertUnprocessable()->assertJsonValidationErrors('items.0.description');
        $this->commit([$this->item(self::PURCHASE, ['date' => '2026-03-22'])])->assertUnprocessable()->assertJsonValidationErrors('items.0.date');
        $this->commit([$this->item(self::PURCHASE, ['amount' => '10.005'])])->assertUnprocessable()->assertJsonValidationErrors('items.0.amount');
    }

    public function test_invalid_text_is_rejected_without_echoing_it(): void
    {
        $response = $this->preview(["MIGROS 45 TL\x07 harcama"])->assertOk()
            ->assertJsonPath('data.items.0.status', 'rejected')
            ->assertJsonPath('data.items.0.reason', 'invalid_text');
        $this->assertStringNotContainsString('MIGROS', $response->getContent());
    }

    public function test_preview_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->preview(['x'])->assertOk();
        }
        $this->preview(['x'])->assertTooManyRequests();
    }

    public function test_preview_query_count_does_not_grow_with_messages(): void
    {
        $one = $this->countQueries(fn () => $this->preview([self::PURCHASE]));
        $many = $this->countQueries(fn () => $this->preview(array_map(
            fn ($i) => "Kartinizla MARKET{$i} isyerinde {$i},50 TL harcama yapildi. ****1234",
            range(1, 50),
        )));

        $this->assertSame($one, $many);
    }

    private function countQueries(callable $run): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_statement_import_recognises_an_sms_record_one_day_apart(): void
    {
        $this->commit([$this->item()])->assertCreated();

        // Banka harcamayı ekstreye bir gün sonra yazmış.
        $csv = "Tarih;Açıklama;Tutar\n20.03.2026;MIGROS KADIKOY;-1.234,56\n21.03.2026;MIGROS KADIKOY;-1.234,56\n";
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.rows.0.duplicate_reason', 'sms')
            // Aynı SMS kaydı ikinci satırı da elemez.
            ->assertJsonPath('data.rows.1.duplicate', false);
    }

    public function test_api_cannot_set_transaction_source(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/transactions', [
            'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense',
            'amount' => '10.00', 'date' => '2026-03-20', 'source' => 'sms',
        ])->assertCreated();

        $this->assertSame(Transaction::SOURCE_MANUAL, Transaction::sole()->source);
    }

    public function test_card_last_four_is_validated_and_exported(): void
    {
        foreach (['12a4', '12345', '٣٤٥٦'] as $bad) {
            $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->bank->id}", ['card_last_four' => $bad])
                ->assertUnprocessable()->assertJsonValidationErrors('card_last_four');
        }
        $this->actingAs($this->user)->putJson("/api/v1/accounts/{$this->bank->id}", ['card_last_four' => '4321'])
            ->assertOk()->assertJsonPath('data.card_last_four', '4321');
    }

    public function test_account_erase_removes_sms_data(): void
    {
        $this->commit([$this->item()])->assertCreated();

        app(AccountEraser::class)->erase($this->user);

        $this->assertSame(0, SmsReceipt::count());
        $this->assertSame(0, SmsPattern::count());
    }

    /** Önizlemeden sonra aynı harcama ekstreyle ya da elle eklenirse SMS ikinci kaydı yazmaz; yeni önizlemede karar kullanıcınındır. */
    public function test_a_record_added_after_the_preview_stops_the_commit(): void
    {
        $asOf = $this->preview([self::PURCHASE])->assertOk()->json('data.as_of');
        $post = fn (int $asOf) => $this->actingAs($this->user)->withHeader('Idempotency-Key', 'sonradan-'.$asOf)
            ->postJson('/api/v1/sms/commit', ['as_of' => $asOf, 'items' => [$this->item()]]);
        $add = fn (array $data) => Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-20', ...$data]);
        // Yalnızca aynı tür, tutar ve ±1 gün durdurur.
        $add(['amount' => '1234.55']);
        $add(['type' => 'income']);
        $add(['date' => '2026-03-21']);
        $same = $add([]);

        $post($asOf)->assertStatus(422)->assertJsonPath('errors', ['items.0.as_of' => [__('errors.sms.stale')]]);
        $this->assertSame([4, 0], [Transaction::count(), SmsReceipt::count()]);

        $again = $this->preview([self::PURCHASE])->assertJsonPath('data.items.0.possible_duplicate', true)->json('data.as_of');
        $this->assertSame($same->id, $again);
        $post($again)->assertCreated();
        $this->assertSame(5, Transaction::count());
    }

    public function test_unrelated_records_after_the_preview_do_not_stop_the_commit(): void
    {
        $asOf = $this->preview([self::PURCHASE])->json('data.as_of');
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-16']);

        $this->actingAs($this->user)->withHeader('Idempotency-Key', 'ilgisiz')
            ->postJson('/api/v1/sms/commit', ['as_of' => $asOf, 'items' => [$this->item()]])->assertCreated();
    }

    /** `as_of` istemciden gelir: 0 gönderilince hesabın bütün geçmişi belleğe alınıyordu (100 bin işlemde 10 sn, 154 MB). */
    public function test_a_zero_as_of_reads_only_the_matching_records(): void
    {
        $history = fn (string $amount, string $date) => Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date]);
        foreach (range(1, 20) as $i) {
            $history((string) $i, '2026-03-19');
            $history('1234.56', CarbonImmutable::parse('2026-03-10')->subDays($i)->toDateString());
        }
        $history('1234.56', '2026-03-18');
        $read = 0;
        Event::listen('eloquent.retrieved: '.Transaction::class, function () use (&$read) {
            $read++;
        });

        $this->actingAs($this->user)->withHeader('Idempotency-Key', 'sifir')->postJson('/api/v1/sms/commit', ['as_of' => 0, 'items' => [$this->item()]])
            ->assertStatus(422)->assertJsonPath('errors', ['items.0.as_of' => [__('errors.sms.stale')]]);
        $this->assertSame(1, $read);
    }
}
