<?php

/*
 * Demo modu: giriş sayfasındaki "Demoyu dene" düğmesi her ziyaretçiye örnek
 * verili, geçici ve yalıtılmış bir hesap açar. Varsayılan kapalıdır; yalnızca
 * tanıtım için kurulan sunucuda açılmalıdır.
 */
return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // Demo hesapları bu süre dolunca finance:prune-demo-users ile silinir.
    'ttl_hours' => (int) env('DEMO_TTL_HOURS', 24),

    // Önceden hazırlanıp bekleyen demo hesabı sayısı. Zamanlayıcı her dakika
    // tamamlar (finance:demo-pool); ziyaretçi bastığında hesap beklemeden
    // verilir. 0: havuz yok, hesap istek anında hazırlanır.
    'pool_size' => (int) env('DEMO_POOL_SIZE', 3),

    // Aynı anda var olabilecek en fazla demo hesabı (toplu hesap açmaya karşı üst sınır).
    'max_active' => (int) env('DEMO_MAX_ACTIVE', 200),
];
