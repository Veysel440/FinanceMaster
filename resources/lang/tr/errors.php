<?php

// İş kurallarının (Action, Service) hata iletileri; web ve API aynı metni kullanır.

return [
    'twoFactor' => [
        'on' => 'İki adımlı doğrulama zaten açık.',
        'start' => 'Önce kurulumu başlatın.',
        'setupCode' => 'Kod hatalı. Uygulamadaki güncel kodu girin.',
        'alreadyOff' => 'İki adımlı doğrulama zaten kapalı.',
        'code' => 'Kod hatalı.',
        'off' => 'İki adımlı doğrulama kapalı.',
        'codeMissing' => 'Doğrulama kodu hatalı ya da eksik.',
        'busy' => 'Önceki deneme işleniyor. Birkaç saniye sonra yeniden deneyin.',
    ],
    'goal' => [
        'contributionLinked' => 'Bu katkı otomatik birikimden geldi ve bir transferle bağlı olabilir. Silmek yerine otomatik birikimi geri al.',
        'archivedContribution' => 'Hedef arşivde. Katkı eklemek ya da silmek için önce hedefi arşivden çıkar.',
        'archivedReverse' => 'Hedef arşivde. Geri almak için önce hedefi arşivden çıkar.',
        'archivedAutosave' => 'Hedef arşivde. Otomatik birikim için önce hedefi arşivden çıkar.',
        'runMissing' => 'Otomatik birikim kaydı bulunamadı.',
        'runReversed' => 'Bu otomatik birikim zaten geri alındı.',
        'runEmpty' => 'Bu ay hedefe para ayrılmadı; geri alınacak bir şey yok.',
        'runAccountArchived' => 'Transferin hesaplarından biri arşivde. Geri almak için önce hesabı arşivden çıkar.',
        'totalMismatch' => 'Hedefin biriken tutarı katkılarla uyuşmuyor; geri alma yapılmadı.',
        'reached' => 'Bu hedefe zaten ulaşıldı; otomatik birikime gerek yok.',
        'autosaveAccount' => 'Otomatik birikim için kredi kartı olmayan, aktif bir hesap seç.',
        'contributionZero' => 'Katkı tutarı sıfır olamaz.',
    ],
    'installment' => [
        'card' => 'Taksit yalnızca etkin bir kredi kartına eklenebilir.',
        'category' => 'Kategori bulunamadı.',
        'limit' => 'En fazla :max aktif taksit planı olabilir.',
        'tooSmall' => 'Tutar taksit sayısına bölünemeyecek kadar küçük.',
        'archivedCard' => 'Arşivlenmiş kartın taksiti kapatılamaz.',
        'inactive' => 'Bu taksit planı artık etkin değil.',
    ],
    'recurring' => [
        'notMatching' => 'Bu gider bekleyen ödemeyle eşleşmiyor. Aynı hesapta ve en çok beş gün uzakta olmalı.',
        'limit' => 'En fazla :max tekrarlayan kural olabilir.',
        'currency' => 'Hesabın para birimi farklı; bu birimde yeni tutarı da gir.',
        'settled' => 'Bu ödeme bu arada kaydedilmiş, atlanmış ya da kuralı değişmiş. Sayfayı yenile.',
        'archived' => 'Kuralın hesabı arşivde. Önce hesabı geri aç ya da kuralın hesabını değiştir.',
    ],
    'rule' => [
        'limit' => 'En fazla :max kural tanımlanabilir.',
        'pattern' => 'Açıklama koşulu en az iki harf içermeli (rakam ve noktalama yok sayılır).',
        'range' => 'Üst sınır alt sınırdan küçük olamaz.',
    ],
    'sms' => [
        'duplicate' => 'Bu SMS zaten kaydedildi.',
        'stale' => 'Önizlemeden sonra bu hesaba aynı kayıt eklenmiş. Hiçbir şey yazılmadı; aynı harcamaysa kaydetmeyin.',
        'otherAccount' => 'Bu düzenli ödeme başka bir hesaba ya da türe ait; hesabı düzelt ya da bağlantıyı kaldır.',
        'noRecurring' => 'Tutarı düzeltilecek düzenli kayıt bu hesapta bulunamadı.',
    ],
    'transfer' => [
        'toAmount' => 'Hesaplar farklı para biriminde (:from → :to). Hesaba giren tutarı da yaz.',
        'sameCurrency' => 'Hesaplar aynı para biriminde; giren tutar çıkan tutarla aynı olmalı.',
        'accounts' => 'Hesaplar aktif ve senin olmalı.',
        'autosaveLinked' => 'Bu transfer otomatik birikimle bir hedefe bağlı. Hedefin katkılarından otomatik birikimi geri al.',
        'portfolioLinked' => 'Bu transfer bir altın ya da döviz kaydına bağlı. Portföydeki kaydı düzelt ya da sil.',
        'debtLinked' => 'Bu transfer bir borca ya da krediye bağlı. Borçlar sayfasındaki kaydı düzelt ya da sil.',
        'circleLinked' => 'Bu transfer gün takibindeki bir döneme bağlı. Gün takibinden geri al.',
        'depositLinked' => 'Bu transfer bir vadeli hesaba bağlı. Vadeli hesap sayfasından düzelt ya da sil.',
    ],
    'profile' => [
        'photo' => 'Görüntü dosyası okunamadı. JPEG ya da PNG yükleyin.',
        'passwordSame' => 'Yeni şifre mevcut şifreden farklı olmalı.',
        'emailPassword' => 'E-posta adresini değiştirmek için mevcut şifreni gir.',
        'passwordOnlyEmail' => 'Mevcut şifre yalnızca e-posta değişirken gönderilir.',
    ],
];
