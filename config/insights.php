<?php

return [
    /*
    | Olağandışı harcama uyarısı (ADR 0026): uyarı için gider, kategorinin
    | ortanca tutarını en az bu kadar aşmalı (ana birim). Oransal olarak
    | olağandışı ama parasal olarak önemsiz farklar (5 TL yerine 20 TL)
    | bildirilmez. Fiyatlar değiştikçe güncellenebilsin diye ayardadır.
    */
    'spending_min_difference' => [
        'TRY' => (int) env('SPENDING_ALERT_MIN_DIFFERENCE_TRY', 250),
        'USD' => (int) env('SPENDING_ALERT_MIN_DIFFERENCE_USD', 10),
        'EUR' => (int) env('SPENDING_ALERT_MIN_DIFFERENCE_EUR', 10),
    ],

    /*
    | Finansal içgörüler (ADR 0062). Karşılaştırma son tam ay ile ondan önceki
    | üç kayıtlı ayın ortalaması arasındadır; yukarıdaki en az tutar farkı burada
    | da geçerlidir. Yüzdeler tam sayıdır.
    */
    'rules' => [
        'category_increase' => 25,   // kategori artışı (%)
        'optional_increase' => 20,   // isteğe bağlı giderin artışı (%)
        'mandatory_points' => 10,    // zorunlu giderin payındaki artış (puan)
        'income_drop' => 20,         // gelir düşüşü (%)
        'savings_points' => 10,      // birikim oranındaki düşüş (puan)
        'debt_points' => 5,          // taksitlerin gelire oranındaki artış (puan)
        'seasonal' => 30,            // geçen yılın aynı ayı ortalamanın üstünde (%)
        'heavy_week' => 150,         // yedi günlük ödemeler / haftalık ortalama gider (%)
        'budget_overrun' => 110,     // dönem sonu tahmini / bütçe (%)
        'fund_drop' => 10,           // fonun 90 günde azalması (%)
        'subscriptions_income' => 3, // aboneliklerin yıllık gelire oranı (%)
        'saving_cut' => 15,          // tasarruf örneğindeki azaltma (%)
        'max_unclassified' => 30,    // sınıflandırılmamış gider bundan fazlaysa sınıf kıyası yapılmaz (%)
    ],
];
