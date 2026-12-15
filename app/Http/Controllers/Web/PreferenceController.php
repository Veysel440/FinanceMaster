<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveLocale;
use App\View\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tarayıcıya ait küçük tercihler: dil ve gizlilik modu. */
class PreferenceController extends Controller
{
    private const ONE_YEAR = 60 * 24 * 365;

    public function locale(Request $request): RedirectResponse
    {
        $validated = $request->validate(['locale' => ['required', Rule::in(ResolveLocale::SUPPORTED)]]);

        // Oturum açmış kullanıcıda dil hesabın ayarıdır (e-postalar da bu dilde gider).
        $request->user()?->update(['locale' => $validated['locale']]);

        return $this->backHere()->withCookie(cookie(ResolveLocale::COOKIE, $validated['locale'], self::ONE_YEAR));
    }

    public function privacy(Request $request): RedirectResponse
    {
        $next = Privacy::enabled() ? 'off' : 'on';

        return $this->backHere()->withCookie(cookie(Privacy::COOKIE, $next, self::ONE_YEAR));
    }

    /**
     * Önceki sayfaya döner, ama yalnızca bu uygulamanın içindeyse: Referer
     * başlığı başka bir siteyi gösteriyorsa ana sayfaya gidilir.
     */
    private function backHere(): RedirectResponse
    {
        $root = rtrim(url('/'), '/');
        $previous = url()->previous();
        $inside = $previous === $root || str_starts_with($previous, $root.'/') || str_starts_with($previous, $root.'?');

        return redirect()->to($inside ? $previous : $root);
    }
}
