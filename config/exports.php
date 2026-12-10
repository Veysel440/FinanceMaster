<?php

/*
 * İşlem listesinin dışa aktarılması (ADR 0029).
 */
return [
    // Tek dosyadaki en fazla satır. Aşılırsa istek 422 ile reddedilir ve
    // kullanıcıdan tarih aralığını daraltması istenir; dosya hiçbir zaman
    // sessizce kesilmez.
    'transactions_max_rows' => (int) env('EXPORT_TRANSACTIONS_MAX_ROWS', 100000),

    // Kullanıcı başına dakikada en fazla indirme.
    'transactions_per_minute' => (int) env('EXPORT_TRANSACTIONS_PER_MINUTE', 6),
];
