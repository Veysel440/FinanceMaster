<?php

/*
| Finansal sağlık puanı (ADR 0061). Ağırlık ya da eşik değişirse `version`
| artırılır: farklı sürümlerin puanları birbiriyle karşılaştırılmaz.
| Uygulama içi bir özettir; resmî kredi notu ya da tavsiye değildir.
*/
return [
    'version' => 1,

    // Toplamı 100. Hesaplanamayan bileşen puana katılmaz, ağırlığı düşer.
    'weights' => [
        'cash_flow' => 25,
        'debt_load' => 20,
        'emergency_fund' => 20,
        'savings_rate' => 15,
        'budget_discipline' => 10,
        'payment_regularity' => 10,
    ],

    // Hesaplanabilen ağırlık bundan azsa toplam puan gösterilmez.
    'min_coverage' => 60,

    // Gelir ve gidere dayanan bileşenler için en az kayıtlı tam ay.
    'min_months' => 2,

    // Düzenli gelirde son üç ay; en düşük aylık gelir en yüksek ayın yarısından azsa on iki ay.
    'months' => ['regular' => 3, 'irregular' => 12],

    // [0 puan, 100 puan]; arası doğrusal. Oranlar on binde birdir (10000 = %100).
    'scales' => [
        'cash_flow' => [7000, 10000],      // giren para / çıkan para
        'debt_load' => [5000, 1000],       // aylık borç ödemesi / aylık gelir
        'savings_rate' => [0, 2000],       // (gelir − gider) / gelir
        'budget_overrun' => [15000, 10000], // harcanan / bütçe
    ],

    // Acil durum fonunda tam puan için kaç aylık zorunlu gider.
    'emergency_months' => 6,

    'budget_periods' => 3,

    'payments' => ['days' => 180, 'grace_days' => 3, 'min_count' => 3],

    'strong_from' => 75,
    'weak_below' => 40,
];
