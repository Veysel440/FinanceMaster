<?php

namespace App\View\Components;

use Closure;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * Lucide simgesi, satır içi SVG olarak (resources/icons, `npm run icons`).
 * Ad yalnızca küçük harf, rakam ve tire olabilir; dosya yolu dışarı taşamaz.
 * Simgeler süs amaçlıdır: varsayılan olarak ekran okuyuculardan gizlenir.
 */
class Icon extends Component
{
    /** @var array<string, string> */
    private static array $paths = [];

    public function __construct(
        public string $name,
        public int $size = 18,
    ) {}

    /**
     * Görünüm katmanı atlanır: SVG doğrudan HtmlString olarak döner. Bir sayfada
     * otuzdan fazla simge olduğundan her biri için derlenmiş bir görünüm dosyası
     * yüklemek kabuğun işleme süresinin yarısını alıyordu.
     *
     * Blade bu kapanışı nitelikler eklendikten sonra, işleme anında çağırır
     * (Factory::renderComponent); nitelik değerleri ComponentAttributeBag
     * tarafından kaçışlanır.
     */
    public function resolveView(): Closure
    {
        return function (array $data): HtmlString {
            $attributes = $data['attributes'] ?? null;

            return new HtmlString(sprintf(
                '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"%2$s>%3$s</svg>',
                $this->size,
                $attributes instanceof ComponentAttributeBag && $attributes->isNotEmpty() ? ' '.$attributes : '',
                self::paths($this->name),
            ));
        };
    }

    public function render(): string
    {
        return '';
    }

    public static function paths(string $name): string
    {
        if (isset(self::$paths[$name])) {
            return self::$paths[$name];
        }

        if (preg_match('/^[a-z0-9-]+$/', $name) !== 1) {
            throw new InvalidArgumentException("Geçersiz simge adı: {$name}");
        }

        $file = resource_path("icons/{$name}.svg");
        $svg = is_file($file) ? (string) file_get_contents($file) : '';
        if (preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $match) !== 1) {
            throw new InvalidArgumentException("Simge bulunamadı: {$name}");
        }

        return self::$paths[$name] = trim((string) preg_replace('/\s+/', ' ', $match[1]));
    }
}
