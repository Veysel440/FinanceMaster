<?php

/*
| Altın, dolar ve euro kurları (ADR 0034).
|
| Ana kaynak Trunçgil Finans'tır: ücretsiz, anahtarsız, dakikada bir yenilenir
| (ayda 100 bin istek sınırı; dakikada bir istek ayda yaklaşık 45 bindir).
| Susarsa dolar ve euro TCMB'nin günlük kurundan gelir.
*/

return [
    'enabled' => (bool) env('MARKET_RATES_ENABLED', true),

    'timeout' => 5,

    'user_agent' => env('MARKET_USER_AGENT', 'KurTakip/1.0'),

    'truncgil' => [
        'url' => 'https://finans.truncgil.com/api/v1/rates',
    ],

    'tcmb' => [
        'url' => 'https://www.tcmb.gov.tr/kurlar/today.xml',
    ],

    // Bu kadar dakikadır yenilenmeyen fiyat "güncel değil" diye gösterilir.
    'stale_minutes' => 15,
    // Dolar ve euro bu kadar dakikadır gelmiyorsa TCMB denenir.
    'fallback_minutes' => 30,
    // Fiyatlar bu kadar dakikadır gelmiyorsa görev hata ile biter (uyarı gider).
    'alert_minutes' => 60,
    // Bir günden kısa sürede bundan büyük değişim (yüzde) hatalı veri sayılır.
    'max_jump_percent' => 20,
];
