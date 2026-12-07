<?php

/*
 * Hazır ekstre şablonları (ADR 0020). Her şablon bir başlık satırı ve
 * hangi alanın hangi sütundan okunacağını söyler. Başlık adları
 * karşılaştırılmadan önce sadeleştirilir (büyük/küçük harf, Türkçe harfler).
 *
 * Bu liste bankaların yaygın dışa aktarım başlıklarından derlendi; gerçek
 * dosyalarla doğrulanmadı. Kullanıcının kendi öğrenilmiş şablonu her zaman
 * önce gelir, bu yüzden yanlış bir hazır şablon kalıcı zarar vermez.
 *
 * invert: harcamaların artı yazıldığı dosyalar (kart ekstreleri).
 */
return [
    [
        'name' => 'Garanti BBVA hesap hareketleri',
        'headers' => ['Tarih', 'Açıklama', 'Etiket', 'Tutar', 'Bakiye', 'Dekont No'],
        'mapping' => ['date' => 'Tarih', 'description' => 'Açıklama', 'amount' => 'Tutar'],
        'invert' => false,
    ],
    [
        'name' => 'İş Bankası hesap hareketleri',
        'headers' => ['Tarih/Saat', 'İşlem', 'Kanal', 'Açıklama', 'İşlem Tutarı', 'Bakiye'],
        'mapping' => ['date' => 'Tarih/Saat', 'description' => 'Açıklama', 'amount' => 'İşlem Tutarı'],
        'invert' => false,
    ],
    [
        'name' => 'Ziraat Bankası hesap hareketleri',
        'headers' => ['Tarih', 'Fiş No', 'Açıklama', 'Borç', 'Alacak', 'Bakiye'],
        'mapping' => ['date' => 'Tarih', 'description' => 'Açıklama', 'debit' => 'Borç', 'credit' => 'Alacak'],
        'invert' => false,
    ],
    [
        'name' => 'Akbank hesap hareketleri',
        'headers' => ['Tarih', 'Saat', 'Açıklama', 'Tutar (TL)', 'Bakiye (TL)'],
        'mapping' => ['date' => 'Tarih', 'description' => 'Açıklama', 'amount' => 'Tutar (TL)'],
        'invert' => false,
    ],
    [
        'name' => 'Enpara hesap hareketleri',
        'headers' => ['Tarih', 'Hareket', 'Tutar', 'Bakiye'],
        'mapping' => ['date' => 'Tarih', 'description' => 'Hareket', 'amount' => 'Tutar'],
        'invert' => false,
    ],
    [
        'name' => 'Yapı Kredi kart ekstresi',
        'headers' => ['İşlem Tarihi', 'Açıklama', 'Taksit', 'Tutar', 'Bonus'],
        'mapping' => ['date' => 'İşlem Tarihi', 'description' => 'Açıklama', 'amount' => 'Tutar'],
        'invert' => true,
    ],
    [
        'name' => 'QNB kart ekstresi',
        'headers' => ['İşlem Tarihi', 'İşlem Açıklaması', 'Tutar', 'Puan'],
        'mapping' => ['date' => 'İşlem Tarihi', 'description' => 'İşlem Açıklaması', 'amount' => 'Tutar'],
        'invert' => true,
    ],
];
