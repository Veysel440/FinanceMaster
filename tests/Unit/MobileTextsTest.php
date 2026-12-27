<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Web metni değişince telefondaki metin de aynı değişiklikte yenilenir. */
class MobileTextsTest extends TestCase
{
    public function test_mobile_texts_match_the_language_files(): void
    {
        $this->artisan('mobile:texts', ['--check' => true])->assertSuccessful();
    }
}
