<?php

namespace Tests\Unit;

use App\Console\Commands\ExportMobileTexts;
use LogicException;
use Tests\TestCase;

/** Web metni değişince telefondaki metin de aynı değişiklikte yenilenir. */
class MobileTextsTest extends TestCase
{
    public function test_mobile_texts_match_the_language_files(): void
    {
        $this->artisan('mobile:texts', ['--check' => true])->assertSuccessful();
    }

    public function test_placeholders_and_plurals_become_icu_messages(): void
    {
        $this->assertSame(
            [
                'card' => 'Kart ****{last4} · %{percent}',
                'quoted' => "''{name}'' can't",
                'nested' => ['done' => '{count, plural, =0 {} =1 {bir işlem} other {{count} işlem, {amount}}}', 'open' => '{count, plural, other {Son {count} ay, {on_time} zamanında}}'],
            ],
            ExportMobileTexts::icu([
                'card' => 'Kart ****:last4 · %:percent',
                'quoted' => "':name'' can't",
                'nested' => ['done' => '{0} |{1} bir işlem|[2,*] :count işlem, :amount', 'open' => '[1,*] Son :count ay, :on_time zamanında'],
            ]),
        );
    }

    public function test_an_unknown_plural_form_is_not_exported_silently(): void
    {
        $this->expectException(LogicException::class);
        ExportMobileTexts::icu(['x' => '{1} bir|birkaç']);
    }
}
