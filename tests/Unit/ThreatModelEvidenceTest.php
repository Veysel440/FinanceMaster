<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Tehdit modelindeki (docs/tehdit-modeli.md) her "kanıt" gerçek bir teste
 * dayanmalı: belgede adı geçen test sınıfı ve yöntemi silinir ya da yeniden
 * adlandırılırsa bu test kırmızıya döner. Belge eskimiş bir güvenceyi
 * kanıtlanmış gibi göstermesin.
 */
class ThreatModelEvidenceTest extends TestCase
{
    public function test_every_referenced_test_exists(): void
    {
        $root = dirname(__DIR__, 2);
        $doc = (string) file_get_contents($root.'/docs/tehdit-modeli.md');
        preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)(?:::(test_[a-z0-9_]+))?\b/', $doc, $matches, PREG_SET_ORDER);
        $this->assertNotEmpty($matches, 'Belgede hiç test göndermesi bulunamadı.');

        $sources = $this->collectSources($root.'/tests');
        $missing = [];
        foreach ($matches as $match) {
            $class = $match[1];
            $method = $match[2] ?? '';
            $source = $sources[$class] ?? null;

            if ($source === null) {
                $missing[] = $class;
            } elseif ($method !== '' && preg_match('/function\s+'.preg_quote($method, '/').'\s*\(/', $source) !== 1) {
                $missing[] = $class.'::'.$method;
            }
        }

        // Sınıfsız yazılan yöntem adları (ör. "`Sinif::test_a`, `test_b`") herhangi bir testte bulunmalı.
        preg_match_all('/`(test_[a-z0-9_]+)`/', $doc, $bare);
        $all = implode("\n", $sources);
        foreach (array_unique($bare[1]) as $method) {
            if (preg_match('/function\s+'.$method.'\s*\(/', $all) !== 1) {
                $missing[] = $method;
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Tehdit modelinde adı geçen ama bulunmayan testler.');
    }

    /** @return array<string, string> Sınıf adı => kaynak. */
    private function collectSources(string $dir): array
    {
        $sources = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                $sources[$file->getBasename('.php')] = (string) file_get_contents($file->getPathname());
            }
        }

        return $sources;
    }
}
