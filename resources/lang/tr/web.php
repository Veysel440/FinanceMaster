<?php

// Yalnızca Blade arayüzüne ait iletiler (next-intl'den çevrilen dosyalarda olmayanlar).

return [
    'meta' => [
        'description' => 'Kişisel finans defteri: gelir, gider, hesaplar, bütçeler ve hedefler.',
    ],
    'categories' => [
        'inUse' => ':name kullanımda: işlemler, bütçeler, tekrarlayan kayıtlar, taksitler ya da kurallar bu kategoriye bağlı. Önce onları başka kategoriye taşı.',
        'inUseShort' => 'Kullanımda; silinemez',
    ],
    'budgets' => [
        'duplicate' => 'Bu kategori için bu ayda zaten bir bütçe var.',
        'badMonth' => 'Ay anlaşılamadı; sayfayı yenileyip tekrar dene.',
        'copied' => '{0} Kopyalanacak yeni bütçe yoktu.|{1} Geçen aydan 1 bütçe kopyalandı.|[2,*] Geçen aydan :count bütçe kopyalandı.',
        'copy' => 'Geçen ayın bütçelerini kopyala (:count)',
        'previous' => 'Önceki ay',
        'next' => 'Sonraki ay',
        'thisMonth' => 'Bu aya dön',
        'pace' => 'Bu hızla ay sonunda :amount',
        'paceTag' => 'Hızlı gidiyor',
        'dailyLeft' => 'Günde :amount harcayabilirsin',
        'final' => 'Ay kapandı',
        'planned' => 'Plan',
        'allBudgeted' => 'Bu ay bütün kategorilerin bütçesi var.',
    ],
    'dashboard' => [
        'otherCurrency' => ':currency hesapları',
        'noSpend' => 'harcama yok',
        'less' => 'Az',
        'more' => 'Çok',
        'noExpense' => 'Bu ay henüz gider yok.',
        'trendSummary' => 'Son on iki ayın aylık gelir ve gider çubukları; her ayın tutarları çubuğun açıklamasında.',
    ],
    'transactions' => [
        'filteredBy' => 'Yalnızca şu hesabın kayıtları:',
        'searchPlaceholder' => 'Açıklama ya da kategori',
        'apply' => 'Süz',
        'dayNet' => 'Günün neti',
        'installment' => 'taksit',
        'installmentLocked' => 'Bu kayıt bir taksit planına ait: tutar, tarih, tür ve hesap plandan yönetilir. Kategori ve açıklamayı değiştirebilirsin.',
        'needAccount' => 'Kayıt yazmak için önce bir hesap aç.',
        'amount' => 'Tutar',
        'currencyHint' => 'Hesabın para birimiyle: :currency',
        'saveAndNew' => 'Yaz ve yenisini aç',
    ],
    'accounts' => [
        'archived' => ':name hareketi olduğu için silinmedi, arşivlendi. Aşağıdan geri açabilirsin.',
        'deleted' => ':name silindi.',
        'totals' => 'Toplam bakiye',
    ],
    'forms' => [
        'expired' => 'Form süresi doldu ya da eksik geldi. Bilgiler korunuyor; yeniden gönder.',
        'inProgress' => 'Bu form az önce gönderildi ve işleniyor. Birkaç saniye bekleyip listeyi kontrol et.',
        'reused' => 'Bu form zaten gönderilmişti. Değişikliklerin korunuyor; yeni kayıt olarak yeniden gönder.',
        'alreadySaved' => 'Bu kayıt zaten yapılmıştı; ikinci kez eklenmedi.',
    ],
    'errors' => [
        'home' => 'Ana sayfaya dön',
        '403' => ['title' => 'Bu sayfayı açma yetkin yok', 'body' => 'Bu işlem bu hesapla ya da bu sunucuda yapılamıyor.'],
        '419' => ['title' => 'Sayfanın süresi doldu', 'body' => 'Form uzun süre açık kaldığı için güvenlik anahtarı yenilendi. Sayfaya dönüp yeniden dene; girdiğin bilgiler kaydedilmedi.'],
        '429' => ['title' => 'Biraz yavaşla', 'body' => 'Kısa sürede çok fazla deneme yapıldı. Bir dakika bekleyip yeniden dene.'],
        '500' => ['title' => 'Bir şeyler ters gitti', 'body' => 'Beklenmeyen bir hata oluştu ve kaydedildi. Biraz sonra yeniden dene.'],
        '503' => ['title' => 'Kısa bir bakım', 'body' => 'Defter şu anda güncelleniyor. Birkaç dakika sonra yeniden dene.'],
    ],
];
