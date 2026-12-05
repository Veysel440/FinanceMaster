<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\StatementParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function csv(string $contents, string $name = 'ekstre.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    /** @param  array<string, mixed>  $extra */
    private function preview(string $contents, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->account->id,
            'file' => $this->csv($contents),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    public function test_turkish_bank_export_is_parsed(): void
    {
        // Windows-1254, banka bilgisi satırları, noktalı virgül, Türkçe sayı biçimi.
        $csv = mb_convert_encoding(
            "Hesap No;TR12 0001\nMüşteri;Deneme\n\nİşlem Tarihi;Açıklama;Tutar;Bakiye\n"
            ."03.03.2026 10:12;MİGROS ŞUBE 12;-245,90;1.000,00\n"
            ."04.03.2026;MAAŞ ÖDEMESİ;45.000,00;46.000,00\n"
            ."05.03.2026;\"Kira; Mart\";-12.500,00;33.500,00\n",
            'Windows-1254', 'UTF-8');

        $this->preview($csv)
            ->assertOk()
            ->assertJsonPath('data.headers', ['İşlem Tarihi', 'Açıklama', 'Tutar', 'Bakiye'])
            ->assertJsonPath('data.mapping.date_column', 0)
            ->assertJsonPath('data.mapping.amount_column', 2)
            ->assertJsonPath('data.date_format', 'd.m.Y')
            ->assertJsonPath('data.rows.0.date', '2026-03-03')
            ->assertJsonPath('data.rows.0.description', 'MİGROS ŞUBE 12')
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '245.90')
            ->assertJsonPath('data.rows.1.type', 'income')
            ->assertJsonPath('data.rows.1.amount', '45000.00')
            ->assertJsonPath('data.rows.2.description', 'Kira; Mart')
            ->assertJsonPath('data.rows.2.error', null);
    }

    public function test_debit_credit_columns_and_english_format(): void
    {
        $this->preview("Date,Description,Debit,Credit\n2026-03-01,Coffee,4.50,\n2026-03-02,Salary,,\"3,200.00\"\n")
            ->assertOk()
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '4.50')
            ->assertJsonPath('data.rows.1.type', 'income')
            ->assertJsonPath('data.rows.1.amount', '3200.00');
    }

    public function test_invalid_rows_are_reported_not_dropped(): void
    {
        $this->preview("Tarih;Açıklama;Tutar\n31.02.2026;Hatalı tarih;-1,00\n01.03.2026;Tutarsız;abc\n02.03.2026;Sıfır;0\n03.03.2026;Doğru;-5\n")
            ->assertOk()
            ->assertJsonPath('data.rows.0.error', 'date_invalid')
            ->assertJsonPath('data.rows.1.error', 'amount_invalid')
            ->assertJsonPath('data.rows.2.error', 'amount_zero')
            ->assertJsonPath('data.rows.3.error', null);
    }

    public function test_manual_mapping_and_invert(): void
    {
        // Kredi kartı: harcamalar artı yazılmış, başlıklar tanınmıyor.
        $this->preview("A;B;C\n01.03.2026;Kahve;45,00\n", [
            'date_column' => 0, 'description_column' => 1, 'amount_column' => 2, 'invert' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '45.00');
    }

    public function test_existing_transactions_are_flagged_as_duplicates_by_count(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => '30', 'date' => '2026-03-01', 'description' => 'Kahve',
        ]);

        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;Kahve;-30\n01.03.2026;Kahve;-30\n")
            ->assertOk()
            ->assertJsonPath('data.rows.0.duplicate', true)
            ->assertJsonPath('data.rows.1.duplicate', false);
    }

    public function test_category_is_suggested_from_history(): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => '100', 'date' => '2026-02-01', 'description' => 'Migros Kadıköy',
        ]);

        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;MIGROS ŞUBE 4411;-245,90\n02.03.2026;Bilinmeyen yer;-10\n")
            ->assertOk()
            ->assertJsonPath('data.rows.0.category_id', $this->market->id)
            ->assertJsonPath('data.rows.1.category_id', null);
    }

    public function test_confirmed_rows_are_imported_atomically(): void
    {
        $rows = [
            ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '245.90', 'description' => 'Migros', 'category_id' => $this->market->id],
            ['date' => '2026-03-02', 'type' => 'income', 'amount' => '45000', 'description' => 'Maaş', 'category_id' => $this->market->id],
        ];

        $this->actingAs($this->user)->postJson('/api/v1/imports', ['account_id' => $this->account->id, 'rows' => $rows])
            ->assertCreated()
            ->assertJsonPath('data.imported', 2);

        $this->assertSame(2, Transaction::where('account_id', $this->account->id)->count());
        $this->actingAs($this->user)->getJson("/api/v1/accounts/{$this->account->id}")
            ->assertJsonPath('data.balance', '44754.10');
    }

    public function test_one_invalid_row_rejects_the_whole_import(): void
    {
        $foreign = Category::factory()->create();

        $this->actingAs($this->user)->postJson('/api/v1/imports', ['account_id' => $this->account->id, 'rows' => [
            ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10', 'category_id' => $this->market->id],
            ['date' => '2026-03-02', 'type' => 'expense', 'amount' => '10', 'category_id' => $foreign->id],
        ]])->assertUnprocessable()->assertJsonValidationErrors('rows.1.category_id');

        $this->assertSame(0, Transaction::count());
    }

    public function test_import_is_idempotent(): void
    {
        $body = ['account_id' => $this->account->id, 'rows' => [
            ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10', 'category_id' => $this->market->id],
        ]];
        $headers = ['Idempotency-Key' => 'ice-aktar-1'];

        $this->actingAs($this->user)->postJson('/api/v1/imports', $body, $headers)->assertCreated();
        $this->actingAs($this->user)->postJson('/api/v1/imports', $body, $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, Transaction::count());
    }

    public function test_cannot_import_into_someone_elses_account(): void
    {
        $other = Account::factory()->create();

        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $other->id, 'file' => $this->csv("Tarih;Tutar\n01.03.2026;-1\n"),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('account_id');

        $this->actingAs($this->user)->postJson('/api/v1/imports', ['account_id' => $other->id, 'rows' => [
            ['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10', 'category_id' => $this->market->id],
        ]])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_amount_parser_formats(): void
    {
        $parser = new StatementParser;

        $this->assertSame(123456, $parser->parseAmount('1.234,56'));
        $this->assertSame(123456, $parser->parseAmount('1,234.56'));
        $this->assertSame(-4590, $parser->parseAmount('-45,90 TL'));
        $this->assertSame(-4590, $parser->parseAmount('(45.90)'));
        $this->assertSame(-4590, $parser->parseAmount('45,90-'));
        $this->assertSame(125000, $parser->parseAmount('₺1.250,00'));
        $this->assertSame(1250, $parser->parseAmount('12,5'));
        $this->assertNull($parser->parseAmount('abc'));
        $this->assertNull($parser->parseAmount('1,2345'));
    }

    public function test_binary_file_is_rejected(): void
    {
        $this->preview("Tarih;Tutar\n01.03.2026;-5\n\0\0\x01PK")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_file_over_two_megabytes_is_rejected(): void
    {
        $line = "01.03.2026;Kahve;-5\n";
        $this->preview("Tarih;Açıklama;Tutar\n".str_repeat($line, intdiv(2100 * 1024, strlen($line))))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_too_many_columns_are_rejected(): void
    {
        $wide = implode(';', array_fill(0, StatementParser::MAX_COLUMNS + 1, 'x'));

        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;Kahve;-5\n{$wide}\n")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_column_limit_itself_is_allowed(): void
    {
        $cells = array_fill(0, StatementParser::MAX_COLUMNS - 3, '');

        $this->preview('Tarih;Açıklama;Tutar;'.implode(';', $cells)."\n01.03.2026;Kahve;-5;".implode(';', $cells)."\n")
            ->assertOk()
            ->assertJsonPath('data.rows.0.amount', '5.00');
    }

    public function test_unclosed_quote_is_rejected_quickly(): void
    {
        // Kapanmamış bir tırnak dosyanın geri kalanını tek kayıt yapar. Eskiden her satırda
        // tampon baştan sayılıyordu (dosya boyunun karesi); şimdi kayıt sınırında durur.
        $started = microtime(true);

        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;\"Kapanmayan;-5\n".str_repeat("a\n", 900_000))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertLessThan(5, microtime(true) - $started);
    }

    public function test_quoted_multiline_description_still_works(): void
    {
        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;\"Kira\nMart\";-5\n02.03.2026;Kahve;-3\n")
            ->assertOk()
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.description', 'Kira Mart');
    }

    public function test_long_header_is_shortened_in_the_response(): void
    {
        $this->preview('Tarih;Açıklama;Tutar;'.str_repeat('B', 1000)."\n01.03.2026;Kahve;-5;1\n")
            ->assertOk()
            ->assertJsonPath('data.headers.3', str_repeat('B', StatementParser::MAX_HEADER_LENGTH));
    }

    public function test_rows_beyond_the_limit_are_not_read(): void
    {
        $csv = "Tarih;Açıklama;Tutar\n".str_repeat("01.03.2026;Kahve;-5\n", StatementParser::MAX_ROWS + 50);

        $this->preview($csv)
            ->assertOk()
            ->assertJsonPath('data.truncated', true)
            ->assertJsonCount(StatementParser::MAX_ROWS, 'data.rows');
    }

    public function test_exactly_the_row_limit_is_not_marked_truncated(): void
    {
        $csv = "Hesap;1\nTarih;Açıklama;Tutar\n".str_repeat("01.03.2026;Kahve;-5\n", StatementParser::MAX_ROWS);

        $this->preview($csv)
            ->assertOk()
            ->assertJsonPath('data.truncated', false)
            ->assertJsonCount(StatementParser::MAX_ROWS, 'data.rows');
    }

    public function test_import_endpoint_is_rate_limited(): void
    {
        $this->actingAs($this->user);
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/imports', ['account_id' => $this->account->id, 'rows' => []], ['Idempotency-Key' => "k{$i}"])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/imports', ['account_id' => $this->account->id, 'rows' => []], ['Idempotency-Key' => 'k10'])
            ->assertTooManyRequests();
    }
}
