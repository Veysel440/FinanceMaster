<?php

namespace Tests\Unit\Backup;

use App\Services\Backup\Exceptions\BackupException;
use App\Services\Backup\StreamingProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class StreamingProcessTest extends TestCase
{
    public function test_streams_large_output_in_chunks(): void
    {
        $chunks = 0;
        $total = 0;
        StreamingProcess::run([PHP_BINARY, '-r', 'for ($i = 0; $i < 200; $i++) { echo str_repeat("x", 10000); }'],
            onOutput: function (string $chunk) use (&$chunks, &$total) {
                $chunks++;
                $total += strlen($chunk);
            });

        $this->assertSame(2_000_000, $total);
        $this->assertGreaterThan(1, $chunks, 'Çıktı tek seferde belleğe alınmamalı.');
    }

    public function test_feeds_input_without_shell_interpretation(): void
    {
        $target = (string) tempnam(sys_get_temp_dir(), 'fmsp');
        try {
            // Argüman kabukta yorumlansaydı ";" ve "$(...)" çalışırdı.
            StreamingProcess::run([PHP_BINARY, '-r', 'file_put_contents($argv[1], stream_get_contents(STDIN));', $target.'; echo $(whoami)'],
                input: (function () {
                    yield "birinci\n";
                    yield str_repeat('y', 300000);
                })());
            $this->assertFileExists($target.'; echo $(whoami)');
            $this->assertSame(300008, filesize($target.'; echo $(whoami)'));
        } finally {
            @unlink($target);
            @unlink($target.'; echo $(whoami)');
        }
    }

    public function test_failure_reports_exit_code_and_stderr(): void
    {
        try {
            StreamingProcess::run([PHP_BINARY, '-r', 'fwrite(STDERR, "erişim reddedildi"); exit(3);'], onOutput: fn () => null);
            $this->fail('Hata yakalanmadı.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('çıkış kodu 3', $e->getMessage());
            $this->assertStringContainsString('erişim reddedildi', $e->getMessage());
        }
    }

    public function test_process_that_stops_reading_input_is_a_failure(): void
    {
        $this->expectException(BackupException::class);
        StreamingProcess::run([PHP_BINARY, '-r', 'fread(STDIN, 10); exit(1);'],
            input: (function () {
                for ($i = 0; $i < 100; $i++) {
                    yield str_repeat('z', 65536);
                }
            })());
    }

    public function test_error_in_our_input_stops_the_process(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('çözme hatası');
        StreamingProcess::run([PHP_BINARY, '-r', 'stream_get_contents(STDIN);'],
            input: (function () {
                yield 'ilk parça';
                throw new RuntimeException('çözme hatası');
            })());
    }

    public function test_missing_binary_is_reported(): void
    {
        $this->expectException(BackupException::class);
        StreamingProcess::run(['olmayan-komut-'.uniqid()], onOutput: fn () => null);
    }
}
