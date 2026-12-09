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
];
