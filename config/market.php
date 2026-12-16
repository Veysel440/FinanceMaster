<?php

/*
| Altın ve döviz kurları (ADR 0034).
|
| Ana kaynak Trunçgil Finans'tır: ücretsiz, anahtarsız, dakikada bir yenilenir
| (ayda 100 bin istek sınırı; dakikada bir istek ayda yaklaşık 45 bindir).
| Susarsa başlıca dövizler TCMB'nin günlük kurundan gelir.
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
        // Yıl-ay ve gün-ay-yıl: kurlar/202511/28112025.xml
        'archive_url' => 'https://www.tcmb.gov.tr/kurlar/%s/%s.xml',
    ],

    // Net varlık geçmişi en çok bu kadar ay geriye bakar; ay sonu kurları tamamlanır.
    'history_months' => 24,
    // Tamamlama görevi bir çalışmada en çok bu kadar saniye sürer; kalanı sonrakine kalır.
    'history_seconds' => 40,

    // Son alım bu kadar saniyeden eskiyse açık sayfanın yenileme isteği fiyatı
    // kendisi aldırır; dakikada en çok bir istek. Görevle birlikte en kötü
    // durumda ayda 90 bin istek eder, sınırın altındadır.
    'on_demand_seconds' => 50,
    // Fiyat bu kadar dakikadan eskiyse sayfa açılır açılmaz yenilenir.
    'overdue_minutes' => 2,
    // Bu kadar dakikadır yenilenmeyen fiyat "güncel değil" diye gösterilir.
    'stale_minutes' => 15,
    // Dolar ve euro bu kadar dakikadır gelmiyorsa TCMB denenir.
    'fallback_minutes' => 30,
    // Fiyatlar bu kadar dakikadır gelmiyorsa görev hata ile biter (uyarı gider).
    'alert_minutes' => 60,
    // Bir günden kısa sürede bundan büyük değişim (yüzde) hatalı veri sayılır.
    'max_jump_percent' => 20,
];
