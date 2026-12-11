<?php

/*
 * Ekstre dosyası ayrıştırma: yalıtım, eşzamanlılık ve geçici dosyalar
 * (ADR 0031). Varsayılanlar 1 GB RAM'li sunucu için ölçülerek seçildi.
 */
return [
    // Aynı anda en fazla kaç dosya ayrıştırılır (tüm kullanıcılar, tek
    // sunucu). Kota doluysa istek kısa bir süre bekler, sonra 503 ve
    // Retry-After döner. Kullanıcı başına hız sınırları ayrıca geçerlidir.
    'parse_concurrency' => max(1, (int) env('IMPORT_PARSE_CONCURRENCY', 2)),

    // Boş yuva için en fazla bekleme (saniye) ve istemciye önerilen yeniden deneme süresi.
    'parse_wait_seconds' => (float) env('IMPORT_PARSE_WAIT_SECONDS', 3),
    'retry_after_seconds' => (int) env('IMPORT_RETRY_AFTER_SECONDS', 5),

    // Yuva kilit dosyalarının dizini (tek sunucunun tüm süreçleri paylaşır).
    'slot_directory' => env('IMPORT_SLOT_DIRECTORY', storage_path('framework/import-slots')),

    // PDF ayrı bir PHP sürecinde ayrıştırılır. Sınırı aşan süreç öldürülür;
    // web süreci etkilenmez.
    'pdf_worker' => [
        // Boşsa çalışan PHP'nin CLI ikilisi bulunur (FrankenPHP içinde de).
        'php_binary' => env('IMPORT_PHP_BINARY'),
        'script' => base_path('bin/pdf-extract.php'),
        'memory_limit' => env('IMPORT_PDF_MEMORY_LIMIT', '128M'),
        'timeout_seconds' => (float) env('IMPORT_PDF_TIMEOUT_SECONDS', 20),
        'max_output_bytes' => (int) env('IMPORT_PDF_MAX_OUTPUT_BYTES', 8 * 1024 * 1024),
    ],

    // Ayrıştırma sırasında diske yazılan ham dosyalar (yalnızca Excel).
    // Uygulama ve zamanlayıcı kapsayıcılarının paylaştığı storage biriminde:
    // temizlik görevi aynı dosyaları görür. Dizin 0700, dosyalar 0600.
    'temp_directory' => env('IMPORT_TEMP_DIRECTORY', storage_path('framework/import-tmp')),

    // Kapanış işlevinin de silemediği (SIGKILL, bellek dolması) dosyalar
    // bu süreden eskiyse ve hiçbir süreç onları tutmuyorsa zamanlanmış
    // görev tarafından silinir.
    'temp_max_age_minutes' => (int) env('IMPORT_TEMP_MAX_AGE_MINUTES', 10),
];
