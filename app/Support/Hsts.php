<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * HSTS değeri. Uygulama alan adının kökündeyse alt alanlar da kapsanır. Alt
 * dizindeyse (ornek.com/finans) alan adı başka sitelerle paylaşılıyordur:
 * yalnızca bu ad kapsanır, ilgisiz alt alanlar bir yıl HTTPS'e zorlanmaz.
 */
final class Hsts
{
    public static function value(Request $request): string
    {
        return 'max-age=31536000'.($request->getBasePath() === '' ? '; includeSubDomains' : '');
    }
}
