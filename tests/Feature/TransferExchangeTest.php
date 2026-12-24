<?php

namespace Tests\Feature;

use App\Actions\Transfers\CreateTransfer;
use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Cards\CardLedger;
use App\Services\NetWorth\NetWorth;
use App\Services\Reconciliation\Reconciliations;
use App\Services\Users\DataExporter;
use App\View\MoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Döviz bozdurma: farklı birimdeki iki hesap arasında iki tutarlı transfer (ADR 0076). */
class TransferExchangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $lira;

    private Account $dollar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->lira = $this->account('Maaş', 'TRY', '1000');
        $this->dollar = $this->account('Dolar', 'USD', '500');
    }

    private function account(string $name, string $currency, string $opening = '0', string $type = 'bank'): Account
    {
        $a = Account::factory()->create(['user_id' => $this->user->id, 'name' => $name, 'currency' => $currency, 'type' => $type, 'opening_balance' => $opening]);
        $a->forceFill(['created_at' => '2026-08-01 09:00:00'])->save();

        return $a;
    }

    /** 100 dolar, 41,25 kurundan liraya. */
    private function exchange(string $day = '2026-12-10', ?Account $from = null, ?Account $to = null, string $amount = '100', string $received = '4125'): Transfer
    {
        return app(CreateTransfer::class)->handle($this->user->id, [
            'from_account_id' => ($from ?? $this->dollar)->id, 'to_account_id' => ($to ?? $this->lira)->id, 'amount' => $amount, 'to_amount' => $received, 'date' => $day,
        ]);
    }

    private function balance(Account $account): string
    {
        $service = app(AccountService::class);
        $one = $service->balanceOf($account)->toDecimal();
        $this->assertSame($one, $service->findFor($this->user->id, $account->id)?->balance->toDecimal());

        return $one;
    }

    public function test_api_writes_both_amounts_and_each_account_moves_in_its_own_currency(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/transfers', [
            'from_account_id' => $this->dollar->id, 'to_account_id' => $this->lira->id, 'amount' => '100', 'to_amount' => '4125.50', 'date' => '2026-12-10',
        ])->assertCreated()->assertJson(['data' => ['amount' => '100.00', 'currency' => 'USD', 'to_amount' => '4125.50', 'to_currency' => 'TRY']]);

        $this->assertSame(['400.00', '5125.50'], [$this->balance($this->dollar), $this->balance($this->lira)]);
        $this->getJson('/api/v1/transfers')->assertJsonPath('data.0.to_amount', '4125.50');
        $this->getJson('/api/v1/reports/summary?period=monthly')->assertJsonPath('data.income', '0.00')->assertJsonPath('data.expense', '0.00');
        $this->artisan('finance:ledger:check')->assertExitCode(0);

        $transfer = Transfer::sole();
        $this->deleteJson("/api/v1/transfers/{$transfer->id}")->assertOk();
        $this->assertSame(['500.00', '1000.00'], [$this->balance($this->dollar), $this->balance($this->lira)]);
        $deleted = AuditLog::where('action', 'transfer.deleted')->sole()->before;
        $this->assertSame([412550, 'TRY'], [$deleted['to_amount_minor'], $deleted['to_currency']]);
        $this->assertArrayNotHasKey('received_minor', $deleted);
    }

    public function test_the_received_amount_is_required_only_between_currencies(): void
    {
        $other = $this->account('Birikim', 'TRY');
        $send = fn (Account $to, array $extra) => $this->actingAs($this->user)->postJson('/api/v1/transfers', [
            'from_account_id' => $this->lira->id, 'to_account_id' => $to->id, 'amount' => '10', 'date' => '2026-12-10', ...$extra,
        ]);
        $send($this->dollar, [])->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
        $send($other, ['to_amount' => '9.99'])->assertUnprocessable()->assertJsonValidationErrors('to_amount');
        foreach (['0', '-1', '1.005', 'abc', ['1']] as $bad) {
            $send($this->dollar, ['to_amount' => $bad])->assertUnprocessable()->assertJsonValidationErrors('to_amount');
        }
        $this->assertSame(0, Transfer::count());

        // Aynı birimde eşit tutar kabul edilir ama ikinci kez saklanmaz.
        $send($other, ['to_amount' => '10.00'])->assertCreated()->assertJsonPath('data.to_amount', '10.00');
        $this->assertNull(Transfer::sole()->to_amount);
    }

    public function test_card_in_another_currency_is_paid_with_the_amount_it_received(): void
    {
        $card = $this->account('Dolar kartı', 'USD', type: 'credit_card');
        $this->exchange(from: $this->lira, to: $card, amount: '825', received: '20');

        $day = CarbonImmutable::parse('2026-12-10');
        $this->assertSame(2000, CardLedger::load([$card->id], $day, $day)->paid($card->id, $day, $day));
        $this->assertSame(0, CardLedger::load([$card->id], $day, $day)->charged($card->id, $day, $day));
    }

    /** Bankanın kuru piyasadan düşükse aradaki fark kur farkıdır; "eklenen kalemler" sayılmaz. */
    public function test_net_worth_books_the_difference_as_exchange_rate_change(): void
    {
        foreach (['2026-09-30', '2026-10-30', '2026-11-30', '2026-12-16'] as $day) {
            DB::table('market_rate_days')->insert(['symbol' => 'usd', 'day' => $day, 'buy' => 420000]);
        }
        $this->exchange();
        $h = app(NetWorth::class)->for($this->user->id, 'TRY', 3);

        $last = $h['changes'][array_key_last($h['changes'])];
        // 100 dolar 4.200 lira değerindeyken 4.125 lira oldu.
        $this->assertSame(['fx' => -7500], array_filter($last));
        $this->assertSame(-7500, end($h['points'])['net'] - $h['points'][0]['net']);
    }

    public function test_reconciliation_and_import_see_each_side_in_its_own_currency(): void
    {
        $this->exchange();
        $amounts = [];
        foreach ([$this->dollar, $this->lira] as $account) {
            $rows = app(Reconciliations::class);
            $method = new \ReflectionMethod($rows, 'read');
            $amounts[] = $method->invoke($rows, $account, '2026-12-16', fn ($q) => $q, fn ($q) => $q, 10)[0]->minor;
        }
        $this->assertSame([-10000, 412500], $amounts);

        // Ekstredeki 4.125 liralık giriş yeni kayıt sayılmaz, bozdurmanın karşılığıdır.
        $csv = "Tarih;Açıklama;Tutar\n10.12.2026;Döviz satış;4125,00\n10.12.2026;Başka giriş;100,00\n";
        $rows = $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->lira->id, 'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.rows');
        $this->assertSame([true, false], array_column($rows, 'duplicate'));
    }

    public function test_page_shows_both_amounts_and_the_rate(): void
    {
        $data = ['from_account_id' => $this->dollar->id, 'to_account_id' => $this->lira->id, 'amount' => '100', 'date' => '2026-12-10'];
        $this->actingAs($this->user)->from('/accounts')->post('/transfers', [...$data, SubmitOnce::FIELD => Str::random(40)])->assertSessionHasErrors('to_account_id');
        $this->post('/transfers', [...$data, 'to_amount' => '4.125,00', SubmitOnce::FIELD => Str::random(40)])->assertSessionHasNoErrors();

        $this->get('/accounts')->assertOk()->assertSeeInOrder(['Dolar → Maaş', '1 USD = 41,2500 TRY', '$100,00', '₺4.125,00']);
        $this->withCookie('privacy', 'on')->get('/accounts')->assertOk()->assertDontSee('₺4.125,00');
    }

    public function test_rate_is_written_in_lira_whichever_way_the_money_goes(): void
    {
        $sell = $this->exchange();
        $buy = $this->exchange(from: $this->lira, to: $this->dollar, amount: '4130', received: '100');
        $cross = $this->exchange(to: $this->account('Avro', 'EUR'), amount: '110', received: '100');

        $rate = fn (Transfer $t, string $locale) => MoneyFormatter::rate($t->amount, $t->received(), $locale);
        $this->assertSame(['1 USD = 41,2500 TRY', '1 USD = 41.3000 TRY', '1 USD = 0,9091 EUR'], [$rate($sell, 'tr'), $rate($buy, 'en'), $rate($cross, 'tr')]);
    }

    public function test_export_keeps_the_received_amount(): void
    {
        $this->exchange();
        $method = new \ReflectionMethod(DataExporter::class, 'sections');
        $row = collect($method->invoke(app(DataExporter::class), $this->user)['transfers'])->first();
        $this->assertSame(['100.00', 'USD', '4125.00', 'TRY'], [$row['amount'], $row['currency'], $row['to_amount'], $row['to_currency']]);
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>}> */
    public static function broken(): iterable
    {
        yield 'tutar var birim yok' => ['transfers_exchange_complete', ['to_currency' => null]];
        yield 'birim var tutar yok' => ['transfers_exchange_complete', ['to_amount_minor' => null]];
        yield 'giren tutar sıfır' => ['transfers_exchange_valid', ['to_amount_minor' => 0]];
        yield 'aynı birim' => ['transfers_exchange_valid', ['to_currency' => 'USD']];
        yield 'çıkan hesap yok' => ['transfers_exchange_valid', ['from_account_id' => null]];
        yield 'hesabın birimi değil' => ['transfers_received_currency_foreign', ['to_currency' => 'EUR']];
    }

    /** @param  array<string, mixed>  $change */
    #[DataProvider('broken')]
    public function test_the_database_rejects_a_broken_exchange(string $constraint, array $change): void
    {
        $id = $this->exchange()->id;
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches("/{$constraint}/");
        DB::table('transfers')->where('id', $id)->update($change);
    }
}
