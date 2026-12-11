<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\User;
use App\Services\Import\Pdf\PdfGuard;
use App\Services\Import\Pdf\PdfStatementExtractor;
use Composer\InstalledVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Depends;
use Symfony\Component\Process\Process;
use Tests\Support\PdfFactory;
use Tests\TestCase;

/**
 * PDF ekstre içe aktarma (ADR 0020). Bütün PDF'ler PdfFactory ile sahte
 * verilerden üretilir.
 */
class PdfImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function preview(string $pdf, ?Account $account = null, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => ($account ?? $this->card)->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.pdf', $pdf),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    /** Başlıklı kart ekstresi: puan sütunu, iki satıra taşan açıklama, ödeme, özet. */
    private function cardStatement(): string
    {
        return PdfFactory::statement([
            [40 => 'KART HESAP OZETI', 330 => 'Hesap Kesim Tarihi: 15.03.2026'],
            [40 => 'Onceki Donem Borcu', 395 => '2.000,00'],
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar', 480 => 'Bonus'],
            [40 => '01.03.2026', 120 => 'MIGROS SUBE 1234', 395 => '1.234,56', 485 => '12,34'],
            [40 => '02.03.2026', 120 => 'KAHVE DUNYASI', 405 => '45,90', 485 => '0,45'],
            [120 => 'ISTANBUL TR'],
            [40 => '05.03.2026', 120 => 'ODEMENIZ ICIN TESEKKURLER', 392 => '-2.000,00'],
            [40 => '10.03.2026', 120 => 'TEKNOSA TELEFON 3/12', 405 => '100,00'],
            [40 => 'Donem Borcu', 395 => '1.380,46'],
            [40 => 'Asgari Odeme Tutari', 405 => '552,18'],
        ]);
    }

    public function test_card_statement_pdf_is_read_into_rows(): void
    {
        $response = $this->preview($this->cardStatement())->assertOk();

        $response
            ->assertJsonPath('data.source', 'pdf')
            ->assertJsonPath('data.headers', ['Islem Tarihi', 'Aciklama', 'Tutar', 'Bonus'])
            ->assertJsonPath('data.mapping.amount_column', 2)
            ->assertJsonPath('data.mapping.invert', true)
            ->assertJsonPath('data.template.source', 'guess')
            ->assertJsonCount(4, 'data.rows')
            ->assertJsonPath('data.rows.0.date', '2026-03-01')
            ->assertJsonPath('data.rows.0.description', 'MIGROS SUBE 1234')
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '1234.56')
            // İkinci satıra taşan işyeri adı açıklamaya eklenir; puan tutar sanılmaz.
            ->assertJsonPath('data.rows.1.description', 'KAHVE DUNYASI ISTANBUL TR')
            ->assertJsonPath('data.rows.1.amount', '45.90')
            // Ödeme karta gelen paradır.
            ->assertJsonPath('data.rows.2.type', 'income')
            ->assertJsonPath('data.rows.2.amount', '2000.00')
            ->assertJsonPath('data.rows.3.installment', ['number' => 3, 'count' => 12])
            // 2000 devreden + 1380,46 harcama − 2000 ödeme = 1380,46 dönem borcu.
            ->assertJsonPath('data.statement.total_due', '1380.46')
            ->assertJsonPath('data.statement.previous', '2000.00')
            ->assertJsonPath('data.statement.rows_net', '-619.54')
            ->assertJsonPath('data.statement.difference', '0.00');
    }

    public function test_missing_row_shows_up_as_a_reconciliation_difference(): void
    {
        $pdf = PdfFactory::statement([
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'],
            [40 => '01.03.2026', 120 => 'MIGROS', 405 => '100,00'],
            [40 => 'Donem Borcu', 405 => '150,00'],
        ]);

        $this->preview($pdf)->assertOk()->assertJsonPath('data.statement.difference', '50.00');
    }

    public function test_header_repeated_on_every_page_is_not_a_row(): void
    {
        $lines = [];
        for ($page = 0; $page < 3; $page++) {
            $lines[] = [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'];
            for ($i = 1; $i <= 9; $i++) {
                $lines[] = [40 => sprintf('%02d.0%d.2026', $i, $page + 1), 120 => "MARKET {$page}-{$i}", 405 => "{$i}0,00"];
            }
        }

        $this->preview(PdfFactory::statement($lines, perPage: 10))
            ->assertOk()
            ->assertJsonCount(27, 'data.rows')
            ->assertJsonPath('data.rows.9.date', '2026-02-01')
            ->assertJsonPath('data.rows.26.description', 'MARKET 2-9');
    }

    public function test_pdf_without_header_offers_every_amount_column(): void
    {
        $pdf = PdfFactory::statement([
            [40 => '01.03.2026', 120 => 'MIGROS', 395 => '1.234,56', 485 => '12,34'],
            [40 => '02.03.2026', 120 => 'KAHVE', 405 => '45,90'],
        ]);

        $this->preview($pdf)
            ->assertOk()
            ->assertJsonPath('data.headers', ['Tarih', 'Açıklama', 'Tutar', 'Tutar 2'])
            ->assertJsonPath('data.mapping.amount_column', 2)
            ->assertJsonPath('data.rows.0.amount', '1234.56')
            ->assertJsonPath('data.rows.1.amount', '45.90');

        // Kullanıcı ikinci tutar sütununu seçebilir.
        $this->preview($pdf, extra: ['date_column' => 0, 'description_column' => 1, 'amount_column' => 3, 'invert' => true])
            ->assertOk()
            ->assertJsonPath('data.template.source', 'manual')
            ->assertJsonPath('data.rows.0.amount', '12.34')
            ->assertJsonPath('data.rows.1.error', 'amount_invalid');
    }

    public function test_bank_account_pdf_with_debit_and_credit_columns(): void
    {
        $bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank']);
        $pdf = PdfFactory::statement([
            [40 => 'Tarih', 120 => 'Aciklama', 330 => 'Borc', 410 => 'Alacak', 490 => 'Bakiye'],
            [40 => '01.03.2026', 120 => 'KIRA', 325 => '12.500,00', 485 => '20.000,00'],
            [40 => '02.03.2026', 120 => 'MAAS', 400 => '45.000,00', 485 => '65.000,00'],
        ]);

        $this->preview($pdf, $bank)
            ->assertOk()
            ->assertJsonPath('data.mapping.invert', false)
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '12500.00')
            ->assertJsonPath('data.rows.1.type', 'income')
            ->assertJsonPath('data.rows.1.amount', '45000.00')
            ->assertJsonPath('data.statement', null);
    }

    // --- Taksitler (ADR 0018 ile bağ) ---

    private function plan(array $overrides = []): InstallmentPlan
    {
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        $plan = new InstallmentPlan([
            'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $category->id,
            'description' => 'Telefon', 'total' => '1200.00', 'installment_count' => 12,
            'purchase_date' => '2026-01-10', 'anchor_on' => '2026-01-15', 'posted_count' => 3, 'status' => 'active',
            ...$overrides,
        ]);
        $plan->save();

        return $plan;
    }

    public function test_installment_already_tracked_by_a_plan_is_flagged(): void
    {
        $this->plan();
        $pdf = PdfFactory::statement([
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'],
            [40 => '15.03.2026', 120 => 'TEKNOSA 3/12', 405 => '100,00'],
            // Plan henüz 5. taksidi yazmadı ama yazacak: yine tekrar.
            [40 => '15.03.2026', 120 => 'TEKNOSA 5/12', 405 => '100,00'],
            // Tutar ya da taksit sayısı tutmuyorsa başka alışveriştir.
            [40 => '15.03.2026', 120 => 'BEYAZ ESYA 3/12', 405 => '250,00'],
            [40 => '15.03.2026', 120 => 'BEYAZ ESYA 3/6', 405 => '100,00'],
        ]);

        $this->preview($pdf)
            ->assertOk()
            ->assertJsonPath('data.rows.0.duplicate', true)
            ->assertJsonPath('data.rows.0.duplicate_reason', 'installment')
            ->assertJsonPath('data.rows.1.duplicate_reason', 'installment')
            ->assertJsonPath('data.rows.2.duplicate', false)
            ->assertJsonPath('data.rows.3.duplicate', false);
    }

    public function test_cancelled_plan_only_covers_installments_it_already_posted(): void
    {
        $this->plan(['status' => 'cancelled', 'posted_count' => 2]);
        $pdf = PdfFactory::statement([
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'],
            [40 => '15.02.2026', 120 => 'TEKNOSA 2/12', 405 => '100,00'],
            [40 => '15.03.2026', 120 => 'TEKNOSA 3/12', 405 => '100,00'],
        ]);

        $this->preview($pdf)
            ->assertOk()
            ->assertJsonPath('data.rows.0.duplicate_reason', 'installment')
            ->assertJsonPath('data.rows.1.duplicate', false);
    }

    public function test_one_plan_installment_matches_only_one_row(): void
    {
        $this->plan();
        $pdf = PdfFactory::statement([
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'],
            [40 => '15.03.2026', 120 => 'TEKNOSA 3/12', 405 => '100,00'],
            [40 => '15.03.2026', 120 => 'BASKA MAGAZA 3/12', 405 => '100,00'],
        ]);

        $this->preview($pdf)
            ->assertOk()
            ->assertJsonPath('data.rows.0.duplicate', true)
            ->assertJsonPath('data.rows.1.duplicate', false);
    }

    // --- Kötü niyetli ya da bozuk dosyalar ---

    public function test_encrypted_pdf_is_rejected(): void
    {
        $pdf = PdfFactory::make([[['x' => 40, 'y' => 800, 'text' => 'X']]], trailerExtra: '/Encrypt 99 0 R ');

        $this->preview($pdf)->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF parolalı. Bankanızdan parolasız ekstre indirin.');
    }

    public function test_compression_bomb_is_rejected_before_parsing(): void
    {
        // ~60 KB'lık dosya açıldığında 64 MB.
        $pdf = PdfFactory::bomb(64 * 1024 * 1024);
        $this->assertLessThan(200 * 1024, strlen($pdf));

        $started = microtime(true);
        $this->preview($pdf)->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.');
        $this->assertLessThan(5.0, microtime(true) - $started);
    }

    /**
     * GHSA-2fjp-6r8q-fg35: kendini (ya da birbirini) çağıran Form XObject
     * pdfparser <= 2.14.0'da sonsuz özyinelemeye girip belleği doldururdu.
     * Bu yakalanamayan ölümcül bir hatadır; asıl kanıt ayrı süreçte, işçiyle
     * aynı dar bellek sınırında alınır. Gerileme olursa test süreci değil,
     * yalnızca alt süreç düşer.
     *
     * @return array<string, mixed>
     */
    private function extractIsolated(string $pdf, string $memoryLimit = '128M'): array
    {
        $path = tempnam(sys_get_temp_dir(), 'fm-pdf-test-');
        file_put_contents($path, $pdf);
        try {
            $process = new Process([PHP_BINARY, '-d', "memory_limit={$memoryLimit}", base_path('tests/Support/pdf-extract.php'), $path]);
            $process->setTimeout(60)->run();
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $process->getExitCode(), 'Alt süreç düştü: '.substr($process->getErrorOutput().$process->getOutput(), 0, 400));

        return json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_self_invoking_form_xobject_cannot_exhaust_the_worker(): void
    {
        foreach (['kendini çağıran' => PdfFactory::selfInvokingForm(), 'karşılıklı döngü' => PdfFactory::selfInvokingForm(cycle: true)] as $case => $pdf) {
            $this->assertLessThan(2048, strlen($pdf), $case);

            $result = $this->extractIsolated($pdf);
            $this->assertTrue($result['ok'], $case);
            $this->assertLessThan(5.0, $result['seconds'], $case);
            $this->assertLessThan(96.0, $result['peak_mb'], $case);
        }
    }

    /**
     * Süreç içinde çalışır; yalıtılmış test geçmeden çalıştırılmaz. Yoksa bir
     * gerileme bütün test sürecini ölümcül bellek hatasıyla düşürürdü.
     */
    #[Depends('test_self_invoking_form_xobject_cannot_exhaust_the_worker')]
    public function test_self_invoking_form_xobject_through_the_api(): void
    {
        // Aynı dosya API'den de geçer: istek 500 ile düşmez, sonuç döner.
        $this->preview(PdfFactory::selfInvokingForm(cycle: true))->assertOk()->assertJsonPath('data.source', 'pdf');
    }

    public function test_deep_and_fanning_form_chains_stay_bounded(): void
    {
        // Döngüsüz zincirin derinliğini PdfGuard'ın akış sınırı keser (MAX_STREAMS);
        // sınırın hemen altındaki en derin zincir de dar bellekte biter.
        // Her Form bir sonrakini iki kez çağırsa da iş üstel büyümez
        // (her XObject sayfa başına bir kez okunur).
        foreach (['derin' => [PdfGuard::MAX_STREAMS - 100, 1], 'yayılan' => [40, 2]] as $case => [$depth, $calls]) {
            $result = $this->extractIsolated(PdfFactory::formChain($depth, $calls));
            $this->assertTrue($result['ok'], $case);
            $this->assertLessThan(20.0, $result['seconds'], $case);
            $this->assertLessThan(112.0, $result['peak_mb'], $case);
        }

        // Sınırın üstü ayrıştırıcıya hiç verilmez.
        $this->preview(PdfFactory::formChain(PdfGuard::MAX_STREAMS + 10))
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.');
    }

    public function test_pdf_parser_is_not_older_than_the_security_fix(): void
    {
        // 2.15.0 öncesi GHSA-2fjp-6r8q-fg35'ten etkilenir; kilit dosyası geri gitmesin.
        $version = ltrim((string) InstalledVersions::getVersion('smalot/pdfparser'), 'v');
        $this->assertTrue(version_compare($version, '2.15.0', '>='), "smalot/pdfparser {$version}");
    }

    public function test_many_small_streams_are_counted_together(): void
    {
        // Her biri tek başına sınırın altında; toplamı değil.
        $streams = array_fill(0, 7, str_repeat('A', 8 * 1024 * 1024));
        $this->assertGreaterThan(PdfGuard::MAX_INFLATED_BYTES, 7 * 8 * 1024 * 1024);
        $pdf = PdfFactory::withStreams($streams);
        unset($streams);

        $this->preview($pdf)->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.');
    }

    public function test_filters_the_bomb_budget_cannot_measure_are_rejected(): void
    {
        $tooComplex = 'PDF okunamayacak kadar büyük ya da karmaşık.';
        $pdf = PdfFactory::withStreams(['x']);

        // Zincir: zlib verisi önce metne kodlanırsa ilk bakışta sıkıştırılmış görünmez.
        foreach (['[/ASCII85Decode /FlateDecode]', '/LZWDecode', '/RunLengthDecode', '[/ASCIIHexDecode /FlateDecode]'] as $filter) {
            $this->preview(str_replace('/Filter /FlateDecode', '/Filter '.$filter, $pdf))
                ->assertUnprocessable()->assertJsonPath('errors.file.0', $tooComplex);
        }
    }

    public function test_stream_count_does_not_double_count_endstream(): void
    {
        // Sınırın yarısından biraz fazla akış: "endstream" de sayılsaydı sınır aşılırdı.
        $pdf = PdfFactory::withStreams(array_fill(0, intdiv(PdfGuard::MAX_STREAMS, 2) + 10, 'q Q'), compress: false);

        $this->preview($pdf)->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF içinde metin yok (taranmış görüntü olabilir). Bankanın dijital ekstresini yükleyin.');
    }

    public function test_endless_continuation_lines_do_not_grow_the_description_quadratically(): void
    {
        $lines = [[40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'], [40 => '01.03.2026', 120 => 'MIGROS', 405 => '10,00']];
        for ($i = 0; $i < 4000; $i++) {
            $lines[] = [120 => str_repeat('DEVAM ', 8)];
        }

        $pdf = PdfFactory::statement($lines, perPage: 5000, leading: 3);
        $started = microtime(true);
        $response = $this->preview($pdf)->assertOk();
        $this->assertLessThan(10.0, microtime(true) - $started);

        // Hücre sınırda durur: binlerce satır bile metni baştan kopyalatamaz.
        $table = app(PdfStatementExtractor::class)->extract($pdf)['table'];
        $this->assertLessThanOrEqual(1024, strlen($table[1][1]));

        $this->assertLessThanOrEqual(255, mb_strlen((string) $response->json('data.rows.0.description')));
        $response->assertJsonPath('data.rows.0.amount', '10.00');
    }

    public function test_pdf_header_is_held_to_the_column_limit(): void
    {
        $header = [40 => 'Tarih', 90 => 'Tutar'];
        for ($i = 0; $i < 60; $i++) {
            $header[140 + $i * 20] = 'S';
        }

        $this->preview(PdfFactory::statement([$header, [40 => '01.03.2026', 90 => '10,00']]))
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'Dosyada çok fazla sütun var (en fazla 50).');
    }

    public function test_page_limit(): void
    {
        $pages = array_fill(0, 51, [['x' => 40, 'y' => 800, 'text' => 'sayfa']]);

        $this->preview(PdfFactory::make($pages))->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF en fazla 50 sayfa olabilir.');
    }

    public function test_scanned_pdf_without_text_is_explained(): void
    {
        $this->preview(PdfFactory::make([[]]))->assertUnprocessable()->assertJsonPath('errors.file.0', 'PDF içinde metin yok (taranmış görüntü olabilir). Bankanın dijital ekstresini yükleyin.');
    }

    public function test_broken_pdf_is_rejected(): void
    {
        $this->preview("%PDF-1.4\n".random_bytes(2000))->assertUnprocessable();
        $this->preview("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF")->assertUnprocessable();
    }

    public function test_pdf_size_limit_is_four_megabytes_and_csv_stays_at_two(): void
    {
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->create('ekstre.pdf', 4097, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $csv = "Tarih;Açıklama;Tutar\n".str_repeat("01.03.2026;KAHVE;-10,00\n", 100_000);
        $this->assertGreaterThan(2 * 1024 * 1024, strlen($csv));
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('errors.file.0', 'CSV dosyası en fazla 2 MB olabilir.');
    }

    public function test_file_extension_does_not_decide_the_format(): void
    {
        // PDF içerikli ".csv" PDF olarak okunur; CSV içerikli ".pdf" CSV olarak.
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $this->cardStatement()),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.source', 'pdf');

        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.pdf', "Tarih;Açıklama;Tutar\n01.03.2026;KAHVE;-10,00\n"),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.source', 'csv');
    }
}
