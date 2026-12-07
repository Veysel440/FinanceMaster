<?php

return [
    /*
    | Hesap silme isteğinden sonra verilerin gerçekten silinmesine kadar geçen
    | gün sayısı. Bu sürede kullanıcı giriş yapıp isteği iptal edebilir; ele
    | geçirilmiş bir oturumla yapılan silme isteği de böylece geri alınabilir.
    | 0: istek anında silinir.
    */
    'deletion_grace_days' => (int) env('ACCOUNT_DELETION_GRACE_DAYS', 7),

    /*
    | Yeni hesap açılabilir mi. Tanıtım sunucusunda kapatılır: ziyaretçiler
    | yalnızca geçici demo hesabıyla dener, gerçek finansal veri girilmez.
    | Kapalıyken kayıt ucu 403 döner; mevcut hesaplar giriş yapabilir.
    */
    'registration_enabled' => (bool) env('REGISTRATION_ENABLED', true),

    /* Kullanıcı başına saatte en fazla veri dışa aktarma. */
    'export_per_hour' => (int) env('DATA_EXPORT_PER_HOUR', 3),
];
