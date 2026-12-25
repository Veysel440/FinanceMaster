<?php

namespace Tests\Feature\Web;

use App\View\Components\Icon;
use App\View\MoneyFormatter;
use App\View\RichText;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Blade arayüzünün yardımcıları: para biçimi, zengin metin ve simgeler. */
class ViewHelpersTest extends TestCase
{
    /** @return array<string, array{int, string, string, string}> */
    public static function amounts(): array
    {
        return [
            'tr TRY' => [123456789, 'TRY', 'tr', '₺1.234.567,89'],
            'tr küçük eksi' => [-5, 'TRY', 'tr', '-₺0,05'],
            'tr sıfır' => [0, 'TRY', 'tr', '₺0,00'],
            'en USD' => [123456789, 'USD', 'en', '$1,234,567.89'],
            'en TRY' => [100, 'TRY', 'en', 'TRY 1.00'],
            'tr EUR' => [99, 'EUR', 'tr', '€0,99'],
            'en en büyük' => [PHP_INT_MAX, 'USD', 'en', '$92,233,720,368,547,758.07'],
            'en en küçük' => [PHP_INT_MIN, 'USD', 'en', '-$92,233,720,368,547,758.08'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_money_is_formatted_exactly(int $minor, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, str_replace("\u{00A0}", ' ', MoneyFormatter::format($minor, $currency, $locale)));
    }

    public function test_axis_amounts_are_short_in_both_languages(): void
    {
        $cases = [[0, '₺0', 'TRY 0'], [250_00, '₺250', 'TRY 250'], [50, '₺0,50', 'TRY 0.50'], [150_000_00, '₺150 bin', 'TRY 150K'], [-500_000_00, '-₺500 bin', '-TRY 500K'],
            [1_500_000_00, '₺1,5 mn', 'TRY 1.5M'], [2_000_000_000_00, '₺2 mr', 'TRY 2B']];
        foreach ($cases as [$minor, $tr, $en]) {
            $this->assertSame($tr, str_replace("\u{A0}", ' ', MoneyFormatter::compact($minor, 'TRY', 'tr')));
            $this->assertSame($en, str_replace("\u{A0}", ' ', MoneyFormatter::compact($minor, 'TRY', 'en')));
        }
        $this->assertSame('$20K', MoneyFormatter::compact(20_000_00, 'USD', 'en'));
    }

    public function test_masked_money_never_contains_digits(): void
    {
        $masked = MoneyFormatter::format(123456, 'TRY', 'tr', masked: true);

        $this->assertDoesNotMatchRegularExpression('/\d/', $masked);
        $this->assertStringContainsString('•••', $masked);
        $this->assertSame('₺1.234,56', MoneyFormatter::format(-123456, 'TRY', 'tr', absolute: true));
    }

    public function test_rich_text_allows_only_named_tags(): void
    {
        $html = RichText::render('<b>Kalın</b> <script>alert(1)</script> <link>bağ</link>', [
            'link' => fn (string $inner) => '<a href="/x">'.$inner.'</a>',
        ])->toHtml();

        $this->assertSame('<strong>Kalın</strong> &lt;script&gt;alert(1)&lt;/script&gt; <a href="/x">bağ</a>', $html);
    }

    public function test_rich_text_escapes_content_inside_allowed_tags(): void
    {
        $this->assertSame('<strong>&lt;img src=x onerror=1&gt;</strong>', RichText::render('<b><img src=x onerror=1></b>')->toHtml());
    }

    public function test_icon_renders_inline_svg_with_escaped_attributes(): void
    {
        // Değişkenden gelen nitelik değeri kaçışlanır.
        $html = Blade::render('<x-icon name="wallet" :size="20" class="text-accent" :data-x="$value" />', ['value' => '"><script>alert(1)</script>']);

        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('class="text-accent"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('data-x="&quot;&gt;&lt;script&gt;', $html);
        $this->assertStringEndsWith('</svg>', $html);
    }

    public function test_icon_name_cannot_leave_the_icon_folder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Icon::paths('../../.env');
    }

    public function test_unknown_icon_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Icon::paths('olmayan-simge');
    }
}
