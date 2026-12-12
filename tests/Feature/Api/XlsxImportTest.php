<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\StatementParser;
use App\Services\Import\Xlsx\XlsxTableReader;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

/** Excel (.xlsx) ekstre içe aktarma ve güvenli okuma (ADR 0030). */
class XlsxImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
    }

    /**
     * En küçük geçerli .xlsx: verilen parçalar varsayılanların üstüne yazılır.
     *
     * @param  array<string, string|null>  $parts  null: parçayı çıkar
     */
    private static function package(array $parts): string
    {
        $defaults = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="'.self::NS.'" xmlns:r="'.self::R.'"><sheets><sheet name="Hesap" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
                .'</Relationships>',
            // Stil 0 genel, 1 yerleşik tarih (14), 2 özel tarih, 3 para (özel, tarih değil).
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="'.self::NS.'"><numFmts count="2"><numFmt numFmtId="164" formatCode="[$-41F]dd\.mm\.yyyy;@"/><numFmt numFmtId="165" formatCode="#,##0.00 &quot;TL&quot;;[Red]-#,##0.00 &quot;TL&quot;"/></numFmts><cellXfs count="4"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/><xf numFmtId="165"/></cellXfs></styleSheet>',
            'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::NS.'"></sst>',
            'xl/worksheets/sheet1.xml' => self::sheet([]),
        ];

        $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (array_merge($defaults, $parts) as $name => $xml) {
            if ($xml !== null) {
                $zip->addFromString($name, $xml);
            }
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** @param  list<string>  $rows  Hazır `<row>` içerikleri. */
    private static function sheet(array $rows, string $before = ''): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.$before.'<worksheet xmlns="'.self::NS.'"><sheetData>';
        foreach ($rows as $i => $cells) {
            $xml .= '<row r="'.($i + 1).'">'.$cells.'</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    /** @param  list<string>  $strings */
    private static function sst(array $strings): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::NS.'">';
        foreach ($strings as $s) {
            $xml .= '<si><t xml:space="preserve">'.htmlspecialchars($s, ENT_XML1).'</t></si>';
        }

        return $xml.'</sst>';
    }

    private static function str(string $ref, string $text): string
    {
        return '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($text, ENT_XML1).'</t></is></c>';
    }

    private static function num(string $ref, string $value, int $style = 0): string
    {
        return '<c r="'.$ref.'"'.($style ? ' s="'.$style.'"' : '').'><v>'.$value.'</v></c>';
    }

    private static function serial(string $date): int
    {
        return (int) (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable($date))->days;
    }

    private function preview(string $bytes, string $name = 'ekstre.xlsx'): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->account->id,
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
        ], ['Accept' => 'application/json']);
    }

    /** @return list<array{0: string|null, 1: string|null, 2: string|null, 3: string|null}> */
    private function rows(TestResponse $response): array
    {
        return collect($response->assertOk()->json('data.rows'))
            ->map(fn (array $r) => [$r['date'], $r['type'], $r['amount'], $r['description']])->all();
    }

    private function assertRejected(string $bytes, string $message): void
    {
        $this->preview($bytes)->assertUnprocessable()->assertJsonFragment(['file' => [$message]]);
    }

    public function test_bank_statement_with_date_cells_and_shared_strings_is_read(): void
    {
        $bytes = self::package([
            'xl/sharedStrings.xml' => self::sst(['Hesap No: TR12 0000', 'İşlem Tarihi', 'Açıklama', 'Tutar', 'Bakiye', 'MİGROS ATAŞEHİR', 'MAAŞ ÖDEMESİ', 'Kira & aidat <Kasım>']),
            'xl/worksheets/sheet1.xml' => self::sheet([
                '<c r="A1" t="s"><v>0</v></c>',
                '',
                '<c r="A3" t="s"><v>1</v></c><c r="B3" t="s"><v>2</v></c><c r="C3" t="s"><v>3</v></c><c r="D3" t="s"><v>4</v></c>',
                self::num('A4', (string) self::serial('2026-11-03'), 1).'<c r="B4" t="s"><v>5</v></c>'.self::num('C4', '-349.99000000000001', 3).self::num('D4', '10000', 3),
                self::num('A5', self::serial('2026-11-15').'.6354166667', 2).'<c r="B5" t="s"><v>6</v></c>'.self::num('C5', '62000', 3),
                self::num('A6', (string) self::serial('2026-11-20'), 2).'<c r="B6" t="s"><v>7</v></c>'.self::num('C6', '-15000.5', 3),
            ]),
        ]);

        $response = $this->preview($bytes);
        $response->assertOk()->assertJsonPath('data.source', 'xlsx')
            ->assertJsonPath('data.headers', ['İşlem Tarihi', 'Açıklama', 'Tutar', 'Bakiye']);
        $this->assertSame([
            ['2026-11-03', 'expense', '349.99', 'MİGROS ATAŞEHİR'],
            ['2026-11-15', 'income', '62000.00', 'MAAŞ ÖDEMESİ'],
            ['2026-11-20', 'expense', '15000.50', 'Kira & aidat <Kasım>'],
        ], $this->rows($response));
    }

    public function test_text_cells_use_the_same_rules_as_csv(): void
    {
        $bytes = self::package([
            'xl/worksheets/sheet1.xml' => self::sheet([
                self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Borç').self::str('D1', 'Alacak'),
                self::str('A2', '05.11.2026').self::str('B2', 'Market').self::str('C2', '1.234,56'),
                self::str('A3', '06.11.2026').self::str('B3', 'İade').self::str('D3', '45,90'),
            ]),
        ]);

        $this->assertSame([
            ['2026-11-05', 'expense', '1234.56', 'Market'],
            ['2026-11-06', 'income', '45.90', 'İade'],
        ], $this->rows($this->preview($bytes)));
    }

    public function test_exported_xlsx_can_be_imported_back(): void
    {
        $category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        foreach ([['expense', '349.99', '2026-11-20', 'Haftalık alışveriş'], ['income', '0.05', '2026-11-21', 'İade'], ['expense', '15000.00', '2026-12-01', '=1+1 & <x>']] as [$type, $amount, $date, $text]) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $date, 'description' => $text]);
        }

        $export = $this->actingAs($this->user)->get('/api/v1/transactions/export?format=xlsx')->assertOk();
        $path = $export->baseResponse->getFile()->getPathname();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        $this->assertSame([
            ['2026-11-20', 'expense', '349.99', 'Haftalık alışveriş'],
            ['2026-11-21', 'income', '0.05', 'İade'],
            ['2026-12-01', 'expense', '15000.00', '=1+1 & <x>'],
        ], $this->rows($this->preview($bytes)));
    }

    public function test_cell_types_rich_text_and_sparse_columns(): void
    {
        $bytes = self::package([
            'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::NS.'">'
                .'<si><r><t>Kalın </t></r><r><rPr><b/></rPr><t>açıklama</t></r><rPh sb="0" eb="1"><t>OKUNUŞ</t></rPh></si><si/></sst>',
            'xl/worksheets/sheet1.xml' => self::sheet([
                self::str('A1', 'Tarih').self::str('C1', 'Açıklama').self::str('E1', 'Tutar'),
                // B ve D boş, adres yok; formül sonucu metin; ISO tarih hücresi.
                '<c r="A2" t="d"><v>2026-11-07T00:00:00</v></c><c r="C2" t="s"><v>0</v></c><c r="E2" t="str"><f>-10-5</f><v>-15</v></c>',
                '<c r="A3" s="1"><v>'.self::serial('2026-11-08').'</v></c><c t="b"><v>1</v></c><c r="C3" t="e"><v>#N/A</v></c><c r="E3"><v>-7.25</v></c>',
                '<c r="A4" t="s"><v>1</v></c>', // yalnızca boş dize: satır atılır
            ]),
        ]);

        $response = $this->preview($bytes)->assertOk();
        $headers = $response->json('data.headers');
        $this->assertSame(['Tarih', 'Açıklama', 'Tutar'], [$headers[0], $headers[2], $headers[4]]);
        $this->assertSame([
            ['2026-11-07', 'expense', '15.00', 'Kalın açıklama'],
            ['2026-11-08', 'expense', '7.25', null],
        ], $this->rows($response));
    }

    public function test_first_visible_sheet_and_1904_dates(): void
    {
        $bytes = self::package([
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="'.self::NS.'" xmlns:r="'.self::R.'"><workbookPr date1904="1"/><sheets>'
                .'<sheet name="Gizli" sheetId="1" state="hidden" r:id="rId9"/><sheet name="Hesap" sheetId="2" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/hidden.xml"/>'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/worksheets/hidden.xml' => self::sheet([self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Tutar'), self::str('A2', '01.01.2026').self::str('B2', 'GİZLİ').self::num('C2', '-1')]),
            'xl/worksheets/sheet1.xml' => self::sheet([
                self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Tutar'),
                // 1904 sisteminde 2026-11-09 = 1900 seri günü − 1462.
                self::num('A2', (string) (self::serial('2026-11-09') - 1462), 1).self::str('B2', 'Görünür').self::num('C2', '-2'),
            ]),
        ]);

        $this->assertSame([['2026-11-09', 'expense', '2.00', 'Görünür']], $this->rows($this->preview($bytes)));
    }

    public function test_rows_beyond_the_limit_are_reported_as_truncated(): void
    {
        $rows = [self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Tutar')];
        for ($i = 0; $i < StatementParser::MAX_ROWS + 50; $i++) {
            $rows[] = self::num('A'.($i + 2), (string) self::serial('2026-11-01'), 1).self::str('B'.($i + 2), 'Satır '.$i).self::num('C'.($i + 2), '-1');
        }

        $response = $this->preview(self::package(['xl/worksheets/sheet1.xml' => self::sheet($rows)]))->assertOk();
        $response->assertJsonPath('data.truncated', true);
        $this->assertCount(StatementParser::MAX_ROWS, $response->json('data.rows'));
    }

    public function test_doctype_xxe_and_entity_expansion_are_rejected(): void
    {
        $message = 'Excel dosyası okunamadı. Dosya bozuk ya da .xlsx değil.';
        $secret = base_path('.env.example');
        $xxe = '<!DOCTYPE worksheet [<!ENTITY xxe SYSTEM "file:///'.str_replace('\\', '/', $secret).'">]>';
        $laughs = '<!DOCTYPE worksheet [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;"><!ENTITY d "&c;&c;&c;&c;&c;&c;&c;&c;&c;&c;">]>';

        $this->assertRejected(self::package(['xl/worksheets/sheet1.xml' => self::sheet([self::str('A1', 'Tarih').'<c r="B1" t="inlineStr"><is><t>&xxe;</t></is></c>'], $xxe)]), $message);
        $this->assertRejected(self::package(['xl/worksheets/sheet1.xml' => self::sheet(['<c r="A1" t="inlineStr"><is><t>&d;</t></is></c>'], $laughs)]), $message);
        $this->assertRejected(self::package(['xl/sharedStrings.xml' => $xxe.'<sst xmlns="'.self::NS.'"><si><t>&xxe;</t></si></sst>']), $message);
        $this->assertRejected(self::package(['xl/workbook.xml' => '<?xml version="1.0"?>'.$xxe.'<workbook xmlns="'.self::NS.'"/>']), $message);
    }

    public function test_relationships_cannot_point_outside_the_package(): void
    {
        foreach (['../../../.env', 'file:///etc/passwd', 'http://kotu.example/sheet.xml', 'C:\\Windows\\win.ini'] as $target) {
            $bytes = self::package([
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="'.htmlspecialchars($target, ENT_XML1 | ENT_QUOTES).'"/></Relationships>',
            ]);
            $this->assertRejected($bytes, 'Excel dosyasında okunacak bir sayfa yok.');
        }

        // Kökün üstüne çıkan yol kırpılıp arşivdeki başka bir parçaya da varmaz.
        $bytes = self::package([
            'evil.xml' => self::sheet([self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Tutar'), self::str('A2', '01.11.2026').self::str('B2', 'SIZMA').self::str('C2', '-1')]),
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="../../evil.xml"/></Relationships>',
        ]);
        $this->assertRejected($bytes, 'Excel dosyasında okunacak bir sayfa yok.');

        // Dış hedef (TargetMode="External") hiç izlenmez.
        $bytes = self::package([
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml" TargetMode="External"/></Relationships>',
        ]);
        $this->assertRejected($bytes, 'Excel dosyasında okunacak bir sayfa yok.');
    }

    public function test_compression_bombs_and_oversized_packages_are_rejected(): void
    {
        $message = 'Excel dosyası açıldığında çok büyük.';

        // Satırlardan önce 17 MB'lık geçerli ama anlamsız öğe: akış bayt sınırında kesilir,
        // gereken satırlara ulaşılamaz; sınırın ötesi açılmaz.
        $padding = str_repeat('<x/>', (int) ((XlsxTableReader::MAX_PART_BYTES + 1024 * 1024) / 4));
        $sheet = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="'.self::NS.'">'.$padding.'<sheetData><row r="1">'.self::str('A1', 'Tarih').'</row></sheetData></worksheet>';
        $bomb = self::package(['xl/worksheets/sheet1.xml' => $sheet]);
        $this->assertLessThan(4 * 1024 * 1024, strlen($bomb), 'Bomba yükleme sınırının altında olmalı.');
        $this->assertRejected($bomb, $message);

        // Tek parça dev metin (libxml'in metin düğümü sınırı) de aynı mesajı verir.
        $text = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="'.self::NS.'"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>'.str_repeat('a', 11 * 1024 * 1024).'</t></is></c></row></sheetData></worksheet>';
        $this->assertRejected(self::package(['xl/worksheets/sheet1.xml' => $text]), $message);

        // Paylaşılan dize tablosu bütün okunmak zorunda: sınırı aşarsa reddedilir.
        $this->assertRejected(self::package(['xl/sharedStrings.xml' => '<?xml version="1.0"?><sst xmlns="'.self::NS.'">'.$padding.'</sst>']), $message);

        // Çok parçalı arşiv.
        $parts = [];
        for ($i = 0; $i <= XlsxTableReader::MAX_ENTRIES; $i++) {
            $parts["xl/media/p{$i}.xml"] = '<a/>';
        }
        $this->assertRejected(self::package($parts), $message);
    }

    public function test_raw_upload_is_removed_even_when_the_process_dies_mid_read(): void
    {
        // Bellek sınırına takılan süreçte finally çalışmaz. Ham ekstrenin
        // geçici kopyası diskte kalmamalı (kapanış işlevi siler). Ayrı süreç,
        // kendine ait boş bir geçici dizinle çalışır.
        $strings = '';
        for ($i = 0; $i < 150_000; $i++) {
            $strings .= "<si><t>dize-{$i}-xxxxxxxxxxxxxxxxxxxx</t></si>";
        }
        $xlsx = self::package(['xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::NS.'">'.$strings.'</sst>']);
        unset($strings);

        $directory = storage_path('framework/testing/xlsx-crash-'.bin2hex(random_bytes(4)));
        mkdir($directory, 0700, true);
        $input = $directory.'.xlsx';
        file_put_contents($input, $xlsx);
        try {
            // 4 MB pay, 150 bin dizeyi tutmaya yetmez: okuma ortasında ölür.
            $process = new Process([PHP_BINARY, '-d', "sys_temp_dir={$directory}", base_path('tests/Support/xlsx-read.php'), $input, '4']);
            $process->setTimeout(60)->run();
            $leftovers = self::filesUnder($directory);
        } finally {
            @unlink($input);
            self::removeTree($directory);
        }

        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('Allowed memory size', $process->getErrorOutput().$process->getOutput());
        $this->assertSame([], $leftovers);
    }

    public function test_legacy_encrypted_corrupt_and_foreign_files_are_rejected_with_clear_messages(): void
    {
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 2048);
        $this->assertRejected($ole, "Dosya eski Excel (.xls) biçiminde ya da parolalı. Excel'in \"Farklı Kaydet\" komutuyla parolasız .xlsx ya da CSV olarak kaydedip yükleyin.");

        $unreadable = 'Excel dosyası okunamadı. Dosya bozuk ya da .xlsx değil.';
        // ZIP ama Excel paketi değil.
        $path = tempnam(sys_get_temp_dir(), 'zip-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('notlar.txt', 'merhaba');
        $zip->close();
        $this->assertRejected((string) file_get_contents($path), $unreadable);
        unlink($path);

        // Yarıda kesilmiş ZIP.
        $valid = self::package(['xl/worksheets/sheet1.xml' => self::sheet([self::str('A1', 'Tarih')])]);
        $this->assertRejected(substr($valid, 0, (int) (strlen($valid) / 2)), $unreadable);

        // Bozuk sayfa XML'i: yarım tablo dönmez, dosya reddedilir (eksik satır sessizce aktarılmaz).
        $broken = self::sheet([
            self::str('A1', 'Tarih').self::str('B1', 'Açıklama').self::str('C1', 'Tutar'),
            self::str('A2', '01.11.2026').self::str('B2', 'Bir').self::str('C2', '-1'),
        ]);
        $broken = str_replace('</sheetData>', '<row r="3"><c r="A3"><v>1</c></row></sheetData>', $broken);
        $this->assertRejected(self::package(['xl/worksheets/sheet1.xml' => $broken]), $unreadable);
    }

    public function test_csv_limits_apply_to_excel_rows(): void
    {
        $this->assertRejected(
            self::package(['xl/worksheets/sheet1.xml' => self::sheet([self::str('A1', 'Tarih').self::str('AZ1', 'çok uzak')])]),
            'Dosyada çok fazla sütun var (en fazla '.StatementParser::MAX_COLUMNS.').',
        );
        $this->preview(self::package(['xl/worksheets/sheet1.xml' => self::sheet([self::str('A1', 'Tarih').self::str('B1', str_repeat('x', StatementParser::MAX_LINE_BYTES))])]))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_preview_learns_and_reuses_templates_like_csv(): void
    {
        $bytes = self::package([
            'xl/worksheets/sheet1.xml' => self::sheet([
                self::str('A1', 'Valör').self::str('B1', 'Detay').self::str('C1', 'Miktar'),
                self::num('A2', (string) self::serial('2026-11-03'), 1).self::str('B2', 'Market').self::num('C2', '-10'),
            ]),
        ]);
        $first = $this->preview($bytes)->assertOk()->json('data');
        $market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);

        $this->actingAs($this->user)->postJson('/api/v1/imports', [
            'account_id' => $this->account->id,
            'rows' => [['date' => '2026-11-03', 'description' => 'Market', 'type' => 'expense', 'amount' => '10.00', 'category_id' => $market->id]],
            'template' => ['headers' => $first['headers'], 'mapping' => $first['mapping']],
        ])->assertCreated();

        $this->preview($bytes)->assertOk()->assertJsonPath('data.template.source', 'user')
            ->assertJsonPath('data.rows.0.duplicate', true);
    }

    public function test_excel_serial_days_match_the_calendar(): void
    {
        foreach (['1900-03-01', '1970-01-01', '2000-02-29', '2024-02-29', '2026-12-31', '2100-03-01', '9999-12-31'] as $date) {
            $this->assertSame($date, XlsxTableReader::serialToDate(self::serial($date)), $date);
            $this->assertSame($date, XlsxTableReader::serialToDate(self::serial($date) + 0.99), $date.' saatli');
        }
        // Excel'in var saydığı 1900-02-29 (60) öncesi bir gün kayıktır.
        $this->assertSame('1900-01-01', XlsxTableReader::serialToDate(1));
        $this->assertSame('1900-02-28', XlsxTableReader::serialToDate(59));
        $this->assertSame('1904-01-01', XlsxTableReader::serialToDate(0, true));
        $this->assertSame('', XlsxTableReader::serialToDate(0));
        $this->assertSame('', XlsxTableReader::serialToDate(-5));
        $this->assertSame('', XlsxTableReader::serialToDate(3e6));
    }

    public function test_date_format_codes_are_recognised(): void
    {
        foreach (['dd.mm.yyyy' => true, 'd/m/yy h:mm' => true, '[$-41F]dd mmmm yyyy' => true, 'h:mm:ss' => true, 'yyyy-mm-dd;@' => true,
            'General' => false, '#,##0.00' => false, '0.00 "TL"' => false, '"Gün "0' => false, '[Red]-#,##0.00' => false, '#,##0.00 _T_L' => false, '\d0' => false] as $code => $date) {
            $this->assertSame($date, XlsxTableReader::isDateCode($code), $code);
        }
    }

    public function test_numbers_are_written_unambiguously(): void
    {
        foreach (['1500' => '1500', '-349.99000000000001' => '-349.99', '0.30000000000000004' => '0.30', '15000.5' => '15000.50',
            '1.234' => '1.2340', '12.3456' => '12.3456', '1.234567890123E+12' => '1234567890123', '-0.001' => '-0.0010', '-1E-12' => '0.00', 'abc' => 'abc', '' => ''] as $in => $out) {
            $this->assertSame($out, XlsxTableReader::number((string) $in), (string) $in);
        }
    }

    /** @return list<string> Dizin altındaki tüm dosyalar (alt dizinler dahil, göreli). */
    private static function filesUnder(string $directory): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = substr((string) $file, strlen($directory) + 1);
        }

        return $files;
    }

    private static function removeTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir((string) $item) : @unlink((string) $item);
        }
        @rmdir($directory);
    }
}
