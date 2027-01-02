<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'header' => [
        'title' => 'Ayarlar',
        'note' => 'Tutarların ve tarihlerin nasıl yazılacağını seç.',
    ],
    'currency' => [
        'label' => 'Para birimi',
        'TRY' => 'Türk lirası (TRY)',
        'USD' => 'ABD doları (USD)',
        'EUR' => 'Euro (EUR)',
    ],
    'locale' => [
        'label' => 'Sayı ve tarih biçimi',
        'tr' => 'Türkçe (1.299,99 ₺ · 3 Ara 2026)',
        'en' => 'English (₺1,299.99 · Dec 3, 2026)',
    ],
    'reminder' => [
        'label' => 'Ödeme hatırlatması',
        'off' => 'Kapalı',
        'days' => ':count gün önce',
        'note' => 'Kart son ödemeleri, tekrarlayan giderler, altın ve para günleri, vadeli hesaplar, bağlı maaşın değişen neti, MTV ve ürün iadesinin son günü için e-posta ve bildirim; her biri bir kez. Garantinin bitişi ile aracın muayene ve sigorta günleri 30, zekât günü 15, kira yenilemesi 35 gün önce hatırlatılır.',
    ],
    'spending' => [
        'label' => 'Olağandışı harcama uyarısı',
        'note' => 'Bir kategoride alışkın olduğunun çok üstünde bir gider girilince bildirim gelir. Tekrarlayan işlemler ve taksitler sayılmaz.',
    ],
    'inflationNotifications' => [
        'label' => 'Aylık enflasyon bildirimi',
        'note' => 'Her ay yeni TÜFE açıklanınca kendi harcamalarına göre enflasyonun resmî oranla karşılaştırılarak bildirilir.',
    ],
    'recurringSuggestions' => [
        'label' => 'Düzenli işlem önerisi',
        'note' => 'Abonelik, fatura ya da maaş gibi düzenli tekrar eden bir kayıt bulununca "tekrarlayan işlem olarak ekleyelim mi?" bildirimi gelir.',
    ],
    'theme' => [
        'legend' => 'Tema',
        'light' => [
            'label' => 'Açık',
            'note' => 'Kâğıt',
        ],
        'dark' => [
            'label' => 'Koyu',
            'note' => 'Gece defteri',
        ],
        'system' => [
            'label' => 'Sistem',
            'note' => 'Cihaza uy',
        ],
    ],
    'saving' => 'Kaydediliyor…',
    'save' => 'Ayarları kaydet',
    'saved' => 'Ayarlar kaydedildi.',
    'saveFailed' => 'Ayarlar kaydedilemedi.',
];
