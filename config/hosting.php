<?php

/*
 * Paylaşımlı barındırma (ADR 0033). Varsayılanlar Docker ve yerel kurulumda
 * hiçbir şeyi değiştirmez.
 */
return [
    /*
    | Zamanlanmış görevler nasıl çalışır:
    | - auto:    proc_open varsa ayrı süreçte, yoksa aynı süreçte sırayla;
    | - process: her zaman ayrı süreçte (Laravel'in kendi davranışı);
    | - inline:  her zaman aynı süreçte.
    */
    'schedule_mode' => env('SCHEDULE_MODE', 'auto'),

    /*
    | Sürekli kuyruk işçisi olmayan sunucuda kuyruğu zamanlayıcı boşaltır:
    | dakikada bir, en fazla `queue_seconds` saniye. İşçi varsa kapalı kalmalı.
    */
    'drain_queue' => (bool) env('QUEUE_VIA_SCHEDULE', false),
    'queue_seconds' => max(1, min(55, (int) env('QUEUE_VIA_SCHEDULE_SECONDS', 50))),
];
