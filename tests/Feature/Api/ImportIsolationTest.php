<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\User;
use App\Services\Import\Isolation\IsolatedPhp;
use App\Services\Import\Isolation\ParserBusy;
use App\Services\Import\Isolation\ParseSlots;
use App\Services\Import\Isolation\SlotLease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\Support\PdfFactory;
use Tests\TestCase;

/**
 * Ayrıştırma yalıtımı ve eşzamanlılık (ADR 0031). Alt süreç davranışları
 * tests/Support/workers altındaki deterministik betiklerle canlandırılır:
 * gerçek süre aşımı (uyuyan süreç), bellek dolması, sonsuz özyineleme,
 * beklenmedik ölüm, bozuk ve sınırsız çıktı. Hiçbiri ortama ya da
 * makinenin hızına bağlı değildir.
 */
class ImportIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Dosyanın içinde geçen ve hiçbir koşulda günlüğe düşmemesi gereken metin. */
    private const MARKER = 'GIZLI-EKSTRE-ISARETI-7731';

    private User $user;

    private Account $card;

    private string $slotDirectory;

    private string $tempDirectory;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);

        $this->slotDirectory = storage_path('framework/testing/slots-'.bin2hex(random_bytes(4)));
        $this->tempDirectory = storage_path('framework/testing/tmp-'.bin2hex(random_bytes(4)));
        config([
            'imports.slot_directory' => $this->slotDirectory,
            'imports.temp_directory' => $this->tempDirectory,
            'imports.parse_concurrency' => 2,
            'imports.parse_wait_seconds' => 0,
        ]);

        Event::listen(MessageLogged::class, function (MessageLogged $e): void {
            $this->logged[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
    }

    protected function tearDown(): void
    {
        foreach ([$this->slotDirectory, $this->tempDirectory] as $directory) {
            foreach ((array) glob($directory.DIRECTORY_SEPARATOR.'*') as $file) {
                @unlink((string) $file);
            }
            @rmdir($directory);
        }
        parent::tearDown();
    }

    /** Alt sürecin girdi ve çıktı dosyaları, süreç nasıl biterse bitsin silinir. */
    private function assertNoTempFilesLeft(): void
    {
        $this->assertSame([], (array) glob($this->tempDirectory.DIRECTORY_SEPARATOR.'*'));
    }

    /**
     * Sınırsız çıktı çağıranın belleğine taşmamalı. Borudan okuyan döngü
     * (Symfony Process) hızlı yazan süreçte tek çağrıda yüzlerce MB
     * biriktiriyordu; CI'da 512 MB sınırına çarptı.
     */
    private function assertCallerMemoryBounded(callable $run): void
    {
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $run();
        $this->assertLessThan(32 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    private function statement(): string
    {
        return PdfFactory::statement([
            [40 => 'Islem Tarihi', 120 => 'Aciklama', 400 => 'Tutar'],
            [40 => '01.03.2026', 120 => self::MARKER, 395 => '1.234,56'],
        ]);
    }

    private function preview(string $file, string $name = 'ekstre.pdf'): TestResponse
    {
        return $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent($name, $file),
        ], ['Accept' => 'application/json']);
    }

    private function useWorker(string $name, array $limits = []): void
    {
        config(['imports.pdf_worker.script' => base_path("tests/Support/workers/{$name}.php"), ...array_combine(
            array_map(fn ($k) => "imports.pdf_worker.{$k}", array_keys($limits)),
            array_values($limits),
        )]);
    }

    private function assertWorkerLogged(string $reason): void
    {
        $this->assertNotEmpty(array_filter($this->logged, fn ($line) => str_contains($line, 'PDF_WORKER_FAILED') && str_contains($line, "\"{$reason}\"")), "Günlükte {$reason} yok.");
    }

    private function assertNothingSensitiveLogged(): void
    {
        foreach ($this->logged as $line) {
            $this->assertStringNotContainsString(self::MARKER, $line);
            $this->assertStringNotContainsString('%PDF', $line);
        }
    }

    // --- Alt süreç sınırları ---

    public function test_real_worker_parses_and_matches_the_contract(): void
    {
        $this->preview($this->statement())->assertOk()
            ->assertJsonPath('data.source', 'pdf')
            ->assertJsonPath('data.rows.0.description', self::MARKER)
            ->assertJsonPath('data.rows.0.amount', '1234.56');
        $this->assertNothingSensitiveLogged();
        $this->assertNoTempFilesLeft();
    }

    public function test_wall_clock_timeout_kills_the_worker(): void
    {
        $this->useWorker('sleep', ['timeout_seconds' => 1]);

        $started = microtime(true);
        $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.');
        $this->assertLessThan(10.0, microtime(true) - $started);
        $this->assertWorkerLogged('timeout');
        $this->assertNothingSensitiveLogged();
        $this->assertNoTempFilesLeft();
    }

    public function test_memory_limit_kills_only_the_worker(): void
    {
        $this->useWorker('memory', ['memory_limit' => '32M']);

        $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.');
        $this->assertWorkerLogged('memory');
        $this->assertNothingSensitiveLogged();
        $this->assertNoTempFilesLeft();
    }

    public function test_endless_recursion_like_ghsa_2fjp_stays_in_the_worker(): void
    {
        // Ayrıştırıcıda G-1 benzeri bir hata geri gelirse: alt süreç ölür,
        // kullanıcı 422 alır, aynı süreç sonraki istekleri yanıtlamaya devam eder.
        $this->useWorker('recursion', ['memory_limit' => '64M']);
        $this->preview($this->statement())->assertUnprocessable();
        $this->assertWorkerLogged('memory');

        config(['imports.pdf_worker.script' => base_path('bin/pdf-extract.php')]);
        $this->preview($this->statement())->assertOk();
        $this->getJson('/api/v1/accounts')->assertOk();
    }

    public function test_real_worker_survives_the_original_ghsa_2fjp_file(): void
    {
        $this->preview(PdfFactory::selfInvokingForm(cycle: true))->assertOk();
    }

    public function test_unexpected_death_is_a_controlled_error(): void
    {
        // Betik girdiyi stderr'e yazıp ölür: stderr günlüğe aktarılmaz.
        $this->useWorker('crash');

        $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamadı. Dosya bozuk olabilir.');
        $this->assertWorkerLogged('crashed');
        $this->assertNoTempFilesLeft();
        $this->assertNothingSensitiveLogged();
    }

    public function test_corrupt_output_is_rejected(): void
    {
        $this->useWorker('garbage');

        $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamadı. Dosya bozuk olabilir.');
        $this->assertWorkerLogged('bad_output');
        $this->assertNothingSensitiveLogged();
    }

    public function test_oversized_output_kills_the_worker(): void
    {
        $this->useWorker('flood', ['max_output_bytes' => 256 * 1024]);

        $started = microtime(true);
        $this->assertCallerMemoryBounded(fn () => $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.'));
        $this->assertLessThan(10.0, microtime(true) - $started);
        $this->assertWorkerLogged('output_too_large');
        $this->assertNoTempFilesLeft();
    }

    public function test_endless_stderr_kills_the_worker(): void
    {
        $this->useWorker('noise');

        $this->assertCallerMemoryBounded(fn () => $this->preview($this->statement())->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF okunamayacak kadar büyük ya da karmaşık.'));
        $this->assertWorkerLogged('output_too_large');
        $this->assertNoTempFilesLeft();
    }

    public function test_output_that_breaks_the_shape_is_never_trusted(): void
    {
        $this->useWorker('reply');
        $cell = str_repeat('a', 5000);
        $replies = [
            '{"ok":true,"table":"x","summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":{"a":["x"]},"summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":[["x",1]],"summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":[["'.$cell.'"]],"summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":['.implode(',', array_fill(0, 2010, '["01.03.2026","x","1,00"]')).'],"summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":[['.implode(',', array_fill(0, 51, '"x"')).']],"summary":{"total_due":null,"previous":null}}',
            '{"ok":true,"table":[["x"]],"summary":{"total_due":"9999","previous":null}}',
            '{"ok":true,"table":[["x"]]}',
            '{"ok":"yes"}',
            '[[[[[[[[[[["derin"]]]]]]]]]]]',
            '{"ok":false,"reason":"binary"}',
        ];

        foreach ($replies as $i => $reply) {
            $this->preview($this->statement()."\n%%REPLY ".$reply)->assertUnprocessable()
                ->assertJsonPath('errors.file.0', 'PDF okunamadı. Dosya bozuk olabilir.', "yanıt {$i}");
        }

        // Alt sürecin bildirdiği PDF nedeni olduğu gibi kullanılır.
        $this->preview($this->statement()."\n%%REPLY ".'{"ok":false,"reason":"pdf_encrypted"}')->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'PDF parolalı. Bankanızdan parolasız ekstre indirin.');
    }

    public function test_worker_gets_no_secrets_no_shell_and_no_files_outside_its_paths(): void
    {
        // Eski değerler geri yüklenir: silinirse sonraki testlerin alt süreçleri veritabanına bağlanamaz.
        [$env, $server] = [$_ENV, $_SERVER];
        putenv('FM_TEST_SECRET=gizli');
        $_ENV['DB_PASSWORD'] = $_SERVER['DB_PASSWORD'] = 'gizli-parola';
        $_SERVER['APP_KEY'] = 'base64:gizli';
        try {
            $output = (new IsolatedPhp)->run(base_path('tests/Support/workers/probe.php'), '', '64M', 10, 1024 * 1024, [base_path('tests/Support/workers'), base_path('vendor'), app_path()]);
        } finally {
            putenv('FM_TEST_SECRET');
            [$_ENV, $_SERVER] = [$env, $server];
        }
        $probe = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        $names = array_map('strtoupper', [...$probe['env'], ...$probe['server_env']]);
        foreach (['FM_TEST_SECRET', 'DB_PASSWORD', 'APP_KEY', 'DB_DATABASE', 'DB_USERNAME', 'MAIL_PASSWORD', 'APP_ENV'] as $secret) {
            $this->assertNotContains($secret, $names);
        }
        $this->assertContains('PATH', $names);
        $this->assertSame([], $probe['functions'], 'Kabuk ve süreç işlevleri kapalı olmalı.');
        $this->assertFalse($probe['url_fopen']);

        if ($probe['open_basedir'] === '') {
            // Yalnızca Windows'ta ASCII dışı proje yolunda (geliştirme makinesi);
            // CI ve kapsayıcı Linux'tur ve bu dal orada çalışmaz.
            $this->assertSame('\\', DIRECTORY_SEPARATOR, 'open_basedir yalnızca Windows geliştirme ortamında atlanabilir.');
            $this->assertMatchesRegularExpression('/[^\x20-\x7E]/', base_path());
            $this->markTestIncomplete('open_basedir bu Windows yolunda uygulanamıyor; Linux CI denetler.');
        }
        $this->assertFalse($probe['composer_json'], 'Proje kökündeki dosyalar okunamamalı.');
        $this->assertFalse($probe['storage'], 'storage okunamamalı.');
    }

    // --- Eşzamanlılık ---

    public function test_full_quota_returns_503_with_retry_after(): void
    {
        $slots = app(ParseSlots::class);
        $leases = [$slots->acquire(), $slots->acquire()];

        $this->preview($this->statement())->assertStatus(503)
            ->assertHeader('Retry-After', '5')
            ->assertJsonPath('message', 'Şu anda çok sayıda dosya işleniyor. Birkaç saniye sonra yeniden deneyin.');
        // Ön yüz başka kökendeyse Retry-After okunabilir olmalı (otomatik yeniden deneme).
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->card->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.pdf', $this->statement()),
        ], ['Accept' => 'application/json', 'Origin' => 'http://localhost:3000'])
            ->assertStatus(503)
            ->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
        // CSV de aynı kotayı paylaşır.
        $this->preview("Tarih;Açıklama;Tutar\n01.03.2026;KAHVE;-10,00\n", 'ekstre.csv')->assertStatus(503);

        // Ayrıştırma sürerken ayrıştırma dışındaki API etkilenmez.
        $this->getJson('/api/v1/accounts')->assertOk();

        $leases[0]->release();
        $this->preview($this->statement())->assertOk();
        $leases[1]->release();
    }

    public function test_slots_are_exclusive_and_released_after_failures(): void
    {
        config(['imports.parse_concurrency' => 1]);
        $slots = app(ParseSlots::class);

        // Aynı süreçte ikinci kilit de alınamaz (FrankenPHP iş parçacıkları).
        $lease = $slots->acquire();
        $this->assertNull($this->tryAcquire());
        $lease->release();

        // Hata, süre aşımı ve bellek dolması yuvayı takılı bırakmaz.
        $this->useWorker('sleep', ['timeout_seconds' => 1]);
        $this->preview($this->statement())->assertUnprocessable();
        $this->useWorker('memory', ['memory_limit' => '32M']);
        $this->preview($this->statement())->assertUnprocessable();
        $this->useWorker('garbage');
        $this->preview($this->statement())->assertUnprocessable();
        $this->preview('%PDF-1.4 bozuk')->assertUnprocessable();

        $this->assertInstanceOf(SlotLease::class, $this->tryAcquire());
    }

    public function test_slot_held_by_a_killed_process_is_freed(): void
    {
        config(['imports.parse_concurrency' => 1]);
        $holder = new Process([PHP_BINARY, base_path('tests/Support/workers/hold-slot.php'), $this->slotDirectory, '1']);
        $holder->setTimeout(60);
        $holder->start();
        try {
            $holder->waitUntil(fn ($type, $out) => str_contains($out, 'held'));

            $this->preview($this->statement())->assertStatus(503);
        } finally {
            // SIGKILL: süreç hiçbir temizlik yapamaz; kilidi işletim sistemi bırakır.
            $holder->stop(0, 9);
        }

        $this->assertFalse($holder->isRunning());
        $this->preview($this->statement())->assertOk();
    }

    public function test_waiting_request_takes_a_slot_as_soon_as_one_frees(): void
    {
        // Yuvayı tutan süreç 1 saniye sonra kendiliğinden çıkar; 5 saniye
        // bekleyebilen istek o anda yuvayı alır, 503 dönmez.
        $holder = new Process([PHP_BINARY, base_path('tests/Support/workers/hold-slot.php'), $this->slotDirectory, '1', '1']);
        $holder->setTimeout(30);
        $holder->start();
        try {
            $holder->waitUntil(fn ($type, $out) => str_contains($out, 'held'));
            $started = microtime(true);
            $lease = (new ParseSlots($this->slotDirectory, 1, 5.0))->acquire();
            $waited = microtime(true) - $started;
        } finally {
            $holder->stop(0, 9);
        }

        $this->assertGreaterThan(0.5, $waited);
        $this->assertLessThan(5.0, $waited);
        $lease->release();
    }

    private function tryAcquire(): ?SlotLease
    {
        try {
            return (new ParseSlots($this->slotDirectory, (int) config('imports.parse_concurrency'), 0.0))->acquire();
        } catch (ParserBusy) {
            return null;
        }
    }
}
