<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Sütun sayısı yalnızca geniş ekran için verilen ızgarada telefondaki tek sütun
 * içeriğinden küçülemez ve sayfa yana taşar; `grid-cols-1` küçülmeye izin verir.
 */
class ResponsiveGridTest extends TestCase
{
    public function test_every_responsive_grid_declares_its_phone_columns(): void
    {
        $checked = 0;
        $missing = [];
        $views = dirname(__DIR__, 2).'/resources/views';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            preg_match_all('/(["\'])([^"\'\n]*\bgrid\b[^"\'\n]*)\1/', (string) file_get_contents($file->getPathname()), $matches);
            foreach ($matches[2] as $classes) {
                if (! preg_match('/(?:^|\s)(?:sm|md|lg|xl|2xl):grid-cols-/', $classes)) {
                    continue;
                }
                $checked++;
                if (! preg_match('/(?:^|\s)grid-cols-/', $classes)) {
                    $missing[] = $file->getFilename().': '.$classes;
                }
            }
        }

        $this->assertGreaterThan(20, $checked);
        $this->assertSame([], $missing);
    }
}
