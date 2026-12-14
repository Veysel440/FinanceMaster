<?php

namespace App\View;

use Closure;
use Illuminate\Support\HtmlString;

/**
 * Çeviri metnindeki <b>, <link> gibi işaretleri güvenle HTML'e çevirir.
 * Önce bütün metin kaçışlanır; ardından yalnızca $tags içinde adı verilen
 * işaretler, içleri (zaten kaçışlanmış) çağırana verilerek değiştirilir.
 * Çeviriye ya da :yer tutuculara sızan başka her etiket düz metin kalır.
 *
 * @param  array<string, Closure(string): string>  $tags
 */
final class RichText
{
    public static function render(string $text, array $tags = []): HtmlString
    {
        $html = e($text);
        $tags += ['b' => fn (string $inner) => '<strong>'.$inner.'</strong>'];

        foreach ($tags as $name => $wrap) {
            $pattern = '/&lt;'.preg_quote($name, '/').'&gt;(.*?)&lt;\/'.preg_quote($name, '/').'&gt;/s';
            $html = (string) preg_replace_callback($pattern, fn (array $m) => $wrap($m[1]), $html);
        }

        return new HtmlString($html);
    }
}
