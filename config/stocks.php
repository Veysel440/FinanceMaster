<?php

/*
| BIST hisseleri (ADR 0077). Kod ve ad listesi OpenFIGI'den haftada bir alınır:
| ücretsiz, anahtarsız. Fiyat bu listede yoktur.
|
| Kapalıyken menü ve sayfa görünmez, liste yenilenmez.
*/

return [
    'enabled' => (bool) env('STOCKS_ENABLED', false),
];
