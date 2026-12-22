<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** "{1} … |[0,*] …" biçimindeki metin __() ile çağrılırsa ekranda ham hâliyle görünür. */
class PluralTextTest extends TestCase
{
    public function test_plural_texts_are_printed_with_trans_choice(): void
    {
        $root = dirname(__DIR__, 2);
        $plural = [];
        foreach (glob($root.'/resources/lang/*/*.php') ?: [] as $file) {
            $this->collect(require $file, basename($file, '.php'), $plural);
        }
        $this->assertNotEmpty($plural);

        $wrong = [];
        foreach (['app', 'resources/views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                preg_match_all("/__\\('([\\w.-]+)'/", (string) file_get_contents((string) $file), $used);
                foreach (array_intersect($used[1], $plural) as $key) {
                    $wrong[] = basename((string) $file).': '.$key;
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    /**
     * @param  array<array-key, mixed>  $texts
     * @param  list<string>  $plural
     */
    private function collect(array $texts, string $prefix, array &$plural): void
    {
        foreach ($texts as $key => $text) {
            if (is_array($text)) {
                $this->collect($text, $prefix.'.'.$key, $plural);
            } elseif (is_string($text) && preg_match('/^\{\d+\}|\|\s*[\[{]/', $text) === 1) {
                $plural[] = $prefix.'.'.$key;
            }
        }
    }
}
