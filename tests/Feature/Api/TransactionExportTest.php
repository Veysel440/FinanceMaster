<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Export\CsvWriter;
use App\Services\Export\TransactionExporter;
use App\Services\Export\XlsxWriter;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PDO;
use SimpleXMLElement;
use Tests\TestCase;
use ZipArchive;

/** İşlem listesini CSV ve Excel olarak dışa aktarma (ADR 0029). */
class TransactionExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['locale' => 'tr', 'currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş hesabı', 'currency' => 'TRY']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);

        $this->add($this->market, 'expense', '349.99', '2026-11-20', 'Haftalık alışveriş');
        $this->add($this->rent, 'expense', '15000.00', '2026-11-01', 'Kasım kirası');
        $this->add($this->market, 'income', '0.05', '2026-11-20', 'İade');
        $this->add($this->rent, 'expense', '15000.00', '2026-12-01', 'Aralık kirası');
    }

    private function add(Category $category, string $type, string $amount, string $date, ?string $description, ?User $owner = null, ?Account $account = null): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => ($owner ?? $this->user)->id,
            'account_id' => ($account ?? $this->bank)->id,
            'category_id' => $category->id,
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'description' => $description,
        ]);
    }

    private function export(string $query, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->get('/api/v1/transactions/export?'.$query, ['Accept' => 'application/json']);
    }

    /** @return list<list<string>> */
    private function csvRows(TestResponse $response, string $delimiter = ';'): array
    {
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $rows = [];
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, substr($body, 3));
        rewind($stream);
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Excel yanıtını istemciye gönderilmiş gibi yazar: geçici dosya,
     * üretimdeki gibi gönderimden sonra silinir. Gönderilmeyen yanıtın
     * dosyası test sonrasında geçici dizinde kalırdı.
     */
    private function send(TestResponse $response): void
    {
        $path = $response->baseResponse->getFile()->getPathname();
        ob_start();
        $response->baseResponse->sendContent();
        ob_end_clean();
        $this->assertFileDoesNotExist($path);
    }

    /**
     * Excel dosyasını açar; paylaşılan dizeleri çözer.
     *
     * @return array{rows: list<array<string, array{type: string, value: string, style: string}>>, sheet: SimpleXMLElement, zip: array<string, string>}
     */
    private function xlsx(TestResponse $response): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Dosya geçerli bir ZIP değil.');
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[$zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($path);

        foreach ($parts as $name => $xml) {
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(@simplexml_load_string($xml), "$name geçerli XML değil.");
            }
        }

        $shared = [];
        foreach (simplexml_load_string($parts['xl/sharedStrings.xml'])->si as $si) {
            $shared[] = (string) $si->t;
        }
        $sheet = simplexml_load_string($parts['xl/worksheets/sheet1.xml']);
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $type = (string) $c['t'];
                $value = match ($type) {
                    's' => $shared[(int) $c->v],
                    'inlineStr' => (string) $c->is->t,
                    default => (string) $c->v,
                };
                $this->assertCount(0, $c->f, 'Hücrede formül olmamalı.');
                $cells[preg_replace('/\d+/', '', (string) $c['r'])] = ['type' => $type, 'value' => $value, 'style' => (string) $c['s']];
            }
            $rows[] = $cells;
        }

        return ['rows' => $rows, 'sheet' => $sheet, 'zip' => $parts];
    }

    public function test_csv_is_turkish_excel_ready_and_chronological(): void
    {
        $response = $this->export('format=csv')->assertOk();

        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('financemaster-islemler-2026-12-10.csv', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("\r\n", $response->streamedContent());

        $this->assertSame([
            ['Tarih', 'Tür', 'Açıklama', 'Kategori', 'Hesap', 'Tutar', 'Para birimi', 'Kaynak'],
            ['2026-11-01', 'Gider', 'Kasım kirası', 'Kira', 'Maaş hesabı', '-15000,00', 'TRY', 'Elle'],
            ['2026-11-20', 'Gider', 'Haftalık alışveriş', 'Market', 'Maaş hesabı', '-349,99', 'TRY', 'Elle'],
            ['2026-11-20', 'Gelir', 'İade', 'Market', 'Maaş hesabı', '0,05', 'TRY', 'Elle'],
            ['2026-12-01', 'Gider', 'Aralık kirası', 'Kira', 'Maaş hesabı', '-15000,00', 'TRY', 'Elle'],
        ], $this->csvRows($response));
    }

    public function test_english_users_get_comma_separated_dot_decimal_csv(): void
    {
        $this->user->update(['locale' => 'en']);
        $response = $this->export('format=csv&from=2026-11-20&to=2026-11-20')->assertOk();

        $this->assertStringContainsString('financemaster-transactions-2026-12-10.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame([
            ['Date', 'Type', 'Description', 'Category', 'Account', 'Amount', 'Currency', 'Source'],
            ['2026-11-20', 'Expense', 'Haftalık alışveriş', 'Market', 'Maaş hesabı', '-349.99', 'TRY', 'Manual'],
            ['2026-11-20', 'Income', 'İade', 'Market', 'Maaş hesabı', '0.05', 'TRY', 'Manual'],
        ], $this->csvRows($response, ','));
    }

    public function test_xlsx_has_real_dates_numbers_and_a_frozen_filtered_header(): void
    {
        $response = $this->export('format=xlsx')->assertOk();

        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('financemaster-islemler-2026-12-10.xlsx', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        ['rows' => $rows, 'sheet' => $sheet, 'zip' => $zip] = $this->xlsx($response);

        $this->assertSame(['Tarih', 'Tür', 'Açıklama', 'Kategori', 'Hesap', 'Tutar', 'Para birimi', 'Kaynak'], array_column($rows[0], 'value'));
        $this->assertCount(5, $rows);

        // 2026-11-01: gerçek tarih hücresi (seri gün, tarih biçimi), tutar gerçek sayı.
        $first = $rows[1];
        $this->assertSame((string) XlsxWriter::serial('2026-11-01'), $first['A']['value']);
        $this->assertSame('2', $first['A']['style']);
        $this->assertSame('', $first['F']['type']);
        $this->assertSame('-15000.00', $first['F']['value']);
        $this->assertSame(['Gider', 'Kasım kirası', 'Kira', 'Maaş hesabı', 'TRY', 'Elle'], [
            $first['B']['value'], $first['C']['value'], $first['D']['value'], $first['E']['value'], $first['G']['value'], $first['H']['value'],
        ]);
        $this->assertSame('0.05', $rows[3]['F']['value']);

        $this->assertSame('frozen', (string) $sheet->sheetViews->sheetView->pane['state']);
        $this->assertSame('A1:H5', (string) $sheet->autoFilter['ref']);
        $this->assertStringContainsString('İşlemler', $zip['xl/workbook.xml']);
        $this->assertStringContainsString('$A$1:$H$5', $zip['xl/workbook.xml']);
    }

    public function test_excel_serial_days_match_the_calendar(): void
    {
        $epoch = new DateTimeImmutable('1899-12-30');
        foreach (['1900-03-01', '1970-01-01', '2000-02-29', '2024-02-29', '2024-03-01', '2026-01-01', '2026-12-31', '2100-03-01'] as $date) {
            $this->assertSame((int) $epoch->diff(new DateTimeImmutable($date))->days, XlsxWriter::serial($date), $date);
        }
        $this->assertSame(25569, XlsxWriter::serial('1970-01-01'));
    }

    public function test_minor_units_become_exact_decimals(): void
    {
        $cases = [0 => '0.00', 5 => '0.05', -1 => '-0.01', 100 => '1.00', -34999 => '-349.99', 123456789 => '1234567.89'];
        foreach ($cases as $minor => $text) {
            $this->assertSame($text, TransactionExporter::decimal($minor));
        }
        $this->assertSame('-349,99', TransactionExporter::decimal(-34999, ','));
    }

    public function test_export_uses_exactly_the_list_filters(): void
    {
        config(['exports.transactions_per_minute' => 100]);
        $other = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Kart', 'currency' => 'TRY']);
        $this->add($this->market, 'expense', '12.00', '2026-11-25', 'Kartla market', account: $other);

        foreach ([
            'q=kira',
            'q=market',
            'type=income',
            'from=2026-11-20&to=2026-11-25',
            "category_id={$this->rent->id}",
            "account_id={$other->id}",
            'q=kira&to=2026-11-30',
        ] as $query) {
            $list = collect($this->actingAs($this->user)->getJson('/api/v1/transactions?'.$query)->assertOk()->json('data'))
                ->pluck('description')->sort()->values()->all();
            $csv = collect(array_slice($this->csvRows($this->export('format=csv&'.$query)->assertOk()), 1))
                ->pluck(2)->sort()->values()->all();
            $this->assertSame($list, $csv, $query);
        }
    }

    public function test_other_users_rows_never_leak_even_with_their_ids(): void
    {
        $stranger = User::factory()->create();
        $theirAccount = Account::factory()->create(['user_id' => $stranger->id, 'currency' => 'TRY']);
        $theirCategory = Category::factory()->create(['user_id' => $stranger->id, 'name' => 'Gizli']);
        $this->add($theirCategory, 'expense', '99.00', '2026-11-15', 'Başkasının kaydı', owner: $stranger, account: $theirAccount);

        foreach (['', "category_id={$theirCategory->id}&", "account_id={$theirAccount->id}&", 'q=Başkası&'] as $query) {
            $csv = $this->export($query.'format=csv')->assertOk()->streamedContent();
            $this->assertStringNotContainsString('Başkasının', $csv, $query);
            $this->assertStringNotContainsString('Gizli', $csv, $query);
        }

        $this->assertCount(1, $this->csvRows($this->export("account_id={$theirAccount->id}&format=csv")));
        ['rows' => $rows] = $this->xlsx($this->export("category_id={$theirCategory->id}&format=xlsx")->assertOk());
        $this->assertCount(1, $rows);
    }

    public function test_formula_injection_is_neutralised_in_csv_and_inert_in_xlsx(): void
    {
        $evil = Category::factory()->create(['user_id' => $this->user->id, 'name' => '+cmd|calc']);
        $account = Account::factory()->create(['user_id' => $this->user->id, 'name' => '@SUM(A1)', 'currency' => 'TRY']);
        $this->add($evil, 'expense', '1.00', '2026-10-01', '=HYPERLINK("http://kotu.example","tikla")', account: $account);
        $this->add($evil, 'expense', '1.00', '2026-10-02', '-2+3', account: $account);
        $this->add($evil, 'expense', '1.00', '2026-10-03', "\t=1+1", account: $account);

        $rows = $this->csvRows($this->export('format=csv&to=2026-10-31')->assertOk());
        $this->assertSame(["'=HYPERLINK(\"http://kotu.example\",\"tikla\")", "'+cmd|calc", "'@SUM(A1)", '-1,00'], [$rows[1][2], $rows[1][3], $rows[1][4], $rows[1][5]]);
        $this->assertSame("'-2+3", $rows[2][2]);
        $this->assertSame("'\t=1+1", $rows[3][2]);

        // Excel'de metin hücresi formül değildir: metin olduğu gibi kalır, <f> yok (xlsx() denetler).
        ['rows' => $x] = $this->xlsx($this->export('format=xlsx&to=2026-10-31')->assertOk());
        $this->assertSame('=HYPERLINK("http://kotu.example","tikla")', $x[1]['C']['value']);
        $this->assertSame('+cmd|calc', $x[1]['D']['value']);
        $this->assertSame('@SUM(A1)', $x[1]['E']['value']);
        foreach (['B', 'C', 'D', 'E', 'G', 'H'] as $col) {
            $this->assertContains($x[1][$col]['type'], ['s', 'inlineStr'], $col);
        }
    }

    public function test_special_characters_survive_both_formats(): void
    {
        $text = "Ali & Veli <dükkân> \"çay\"; 'şeker', 1.234,50 TL\nikinci satır";
        $this->add($this->market, 'expense', '1.00', '2026-09-01', $text);
        $this->add($this->market, 'expense', '2.00', '2026-09-02', "kontrol\x01\x08karakteri\u{FFFE}");
        $this->add($this->market, 'expense', '3.00', '2026-09-03', null);

        $rows = $this->csvRows($this->export('format=csv&to=2026-09-30')->assertOk());
        $this->assertSame($text, $rows[1][2]);
        $this->assertSame('', $rows[3][2]);

        ['rows' => $x] = $this->xlsx($this->export('format=xlsx&to=2026-09-30')->assertOk());
        $this->assertSame($text, $x[1]['C']['value']);
        // XML 1.0'da yasak karakterler atılır, dosya açılır kalır.
        $this->assertSame('kontrolkarakteri', $x[2]['C']['value']);
        $this->assertArrayNotHasKey('C', $x[3]);
        $this->assertSame('-3.00', $x[3]['F']['value']);
    }

    public function test_category_and_account_names_are_escaped_in_the_shared_string_table(): void
    {
        $category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Ev & <Bahçe>']);
        $account = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Kart "Gold"', 'currency' => 'TRY']);
        $this->add($category, 'expense', '1.00', '2026-08-01', 'x', account: $account);
        $this->add($category, 'expense', '2.00', '2026-08-02', 'y', account: $account);

        // xlsx() her parçanın geçerli XML olduğunu denetler.
        ['rows' => $x, 'zip' => $zip] = $this->xlsx($this->export('format=xlsx&to=2026-08-31')->assertOk());
        foreach ([1, 2] as $i) {
            $this->assertSame('Ev & <Bahçe>', $x[$i]['D']['value']);
            $this->assertSame('Kart "Gold"', $x[$i]['E']['value']);
            $this->assertSame('s', $x[$i]['D']['type']);
        }
        // Aynı ad tabloda bir kez yer alır.
        $this->assertSame(1, substr_count($zip['xl/sharedStrings.xml'], 'Bahçe'));
    }

    public function test_empty_selection_gives_a_header_only_file(): void
    {
        $this->assertCount(1, $this->csvRows($this->export('format=csv&from=2030-01-01')->assertOk()));

        ['rows' => $rows, 'sheet' => $sheet] = $this->xlsx($this->export('format=xlsx&from=2030-01-01')->assertOk());
        $this->assertCount(1, $rows);
        $this->assertSame('A1:H1', (string) $sheet->autoFilter['ref']);
    }

    public function test_row_limit_rejects_instead_of_truncating(): void
    {
        config(['exports.transactions_max_rows' => 4]);
        $this->export('format=csv')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'transactions.exported')->count());

        config(['exports.transactions_max_rows' => 3]);
        $this->export('format=xlsx')->assertUnprocessable()
            ->assertJsonValidationErrors('from')
            ->assertJsonFragment(['from' => ['Dosyaya en fazla 3 işlem sığar, seçimde 4 işlem var. Tarih aralığını daraltın.']]);
        $this->assertSame(1, AuditLog::where('action', 'transactions.exported')->count());

        // Daraltılan seçim sınırın altına iner.
        $this->send($this->export('format=xlsx&from=2026-11-15')->assertOk());
    }

    public function test_rows_read_after_counting_cannot_exceed_the_limit(): void
    {
        $rows = iterator_to_array(app(TransactionExporter::class)->rows($this->user->id, [], 2), false);
        $this->assertCount(2, $rows);
        $this->assertSame('2026-11-01', $rows[0]->date);
    }

    public function test_every_export_is_audited_without_the_search_text(): void
    {
        $this->send($this->export('format=xlsx&q=kira')->assertOk());

        $log = AuditLog::where('action', 'transactions.exported')->sole();
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertStringNotContainsString('kira', json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('xlsx', json_encode($log->toArray()));
    }

    public function test_requests_are_validated_and_authenticated(): void
    {
        // Rota kaynak rotasından önce: "export" işlem kimliği sanılmaz.
        $this->export('')->assertUnprocessable()->assertJsonValidationErrors('format');
        $this->export('format=pdf')->assertUnprocessable()->assertJsonValidationErrors('format');
        $this->export('format=csv&from=2026-12-01&to=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->export('format=csv&q='.str_repeat('a', 101))->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/transactions/export?format=csv')->assertUnauthorized();
    }

    public function test_downloads_are_rate_limited_per_user(): void
    {
        config(['exports.transactions_per_minute' => 2]);
        $this->export('format=csv')->assertOk();
        $this->export('format=csv')->assertOk();
        $this->export('format=csv')->assertTooManyRequests();

        // Başka kullanıcının sayacı ayrıdır.
        $other = User::factory()->create();
        $this->export('format=csv', $other)->assertOk();
    }

    public function test_temporary_xlsx_file_is_deleted_after_sending(): void
    {
        $response = $this->export('format=xlsx')->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertFileExists($path);

        ob_start();
        $response->baseResponse->sendContent();
        $sent = (string) ob_get_clean();

        $this->assertStringStartsWith('PK', $sent);
        $this->assertFileDoesNotExist($path);
    }

    public function test_streaming_leaves_the_connection_buffered_even_when_abandoned(): void
    {
        $pdo = DB::connection()->getReadPdo();
        if (! in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Tamponsuz okuma yalnızca MySQL\'de.');
        }

        $this->export('format=csv')->assertOk()->streamedContent();
        $this->assertTrue((bool) $pdo->getAttribute(constant(defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')));

        // Yarıda bırakılan okuma (kopan indirme) bağlantıyı kilitlemez.
        $rows = app(TransactionExporter::class)->rows($this->user->id, [], 100);
        $rows->current();
        unset($rows);
        $this->assertTrue((bool) $pdo->getAttribute(constant(defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')));
        $this->assertSame(4, Transaction::where('user_id', $this->user->id)->count());
    }

    public function test_exported_csv_can_be_imported_back(): void
    {
        $csv = $this->export('format=csv')->assertOk()->streamedContent();

        $preview = $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->bank->id,
            'file' => UploadedFile::fake()->createWithContent('islemler.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()->json('data');

        $rows = collect($preview['rows'])->map(fn (array $r) => [$r['date'], $r['type'], $r['amount'], $r['description']])->all();
        $this->assertSame([
            ['2026-11-01', 'expense', '15000.00', 'Kasım kirası'],
            ['2026-11-20', 'expense', '349.99', 'Haftalık alışveriş'],
            ['2026-11-20', 'income', '0.05', 'İade'],
            ['2026-12-01', 'expense', '15000.00', 'Aralık kirası'],
        ], $rows);
    }

    public function test_csv_guard_only_touches_formula_starts(): void
    {
        foreach (['Market' => 'Market', '' => '', '1+1' => '1+1', 'a=b' => 'a=b', '=1' => "'=1", '@x' => "'@x", '+9' => "'+9", '-9' => "'-9"] as $in => $out) {
            $this->assertSame($out, CsvWriter::guard((string) $in));
        }
        $this->assertSame('', CsvWriter::guard(null));
    }
}
