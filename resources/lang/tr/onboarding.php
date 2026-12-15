<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'eyebrow' => 'Defteri kuralım',
    'title' => 'Hoş geldin, :name',
    'titleAnonymous' => 'Hoş geldin',
    'intro' => 'Dört kısa adım. Hepsi atlanabilir; sonradan ilgili sayfadan da yapabilirsin.',
    'progressLabel' => 'Kurulum adımları',
    'stepDone' => '(tamamlandı)',
    'skip' => 'Bu adımı atla',
    'skipAll' => 'Kurulumu atla, defteri aç',
    'continue' => 'Devam',
    'optional' => '(isteğe bağlı)',
    'chooseCategory' => 'Kategori seç…',
    'finished' => 'Defterin hazır.',
    'steps' => [
        'currency' => [
            'short' => 'Para birimi',
            'title' => 'Hangi para birimiyle tutuyorsun?',
            'hint' => 'Raporlar ve bütçeler bu birimle hesaplanır. Başka birimde hesap da açabilirsin.',
        ],
        'account' => [
            'short' => 'Hesap',
            'title' => 'İlk hesabını aç',
            'hint' => 'Paranın durduğu yer: maaş hesabı, cüzdan, kredi kartı. Bakiyeyi kayıtlardan biz hesaplarız.',
            'existing' => '{1} Zaten bir hesabın var. İstersen bir tane daha aç ya da bu adımı atla.|[0,*] Zaten :count hesabın var. İstersen bir tane daha aç ya da bu adımı atla.',
            'submit' => 'Hesabı aç',
        ],
        'entry' => [
            'short' => 'İlk kayıt',
            'title' => 'İlk kaydını yaz',
            'hint' => 'Bugün yaptığın bir harcama ya da aldığın bir ödeme. Tarih bugün olarak yazılır.',
            'submit' => 'Deftere yaz',
        ],
        'budget' => [
            'short' => 'Bütçe',
            'title' => 'Bir kategoriye sınır koy',
            'hint' => 'Bu ay için. Harcama sınırın %80\'ine ve %100\'üne ulaşınca haber veririz.',
            'submit' => 'Bütçeyi koy ve bitir',
        ],
    ],
    'fields' => [
        'accountName' => 'Hesap adı',
        'accountNamePlaceholder' => 'Örn. Maaş hesabı',
        'accountType' => 'Tür',
        'openingBalance' => 'Şu anki bakiye (:currency)',
        'openingBalanceHint' => 'Kredi kartı borcu için eksi yaz. Boş bırakırsan sıfırdan başlar.',
        'entryType' => 'Kayıt türü',
        'amount' => 'Tutar (:currency)',
        'category' => 'Kategori',
        'description' => 'Açıklama',
        'descriptionPlaceholder' => 'Örn. Haftalık alışveriş',
        'monthlyLimit' => 'Aylık sınır (:currency)',
        'monthlyLimitHint' => 'Sonradan Bütçeler sayfasından değiştirebilirsin.',
    ],
    'currencies' => [
        'TRY' => 'Türk lirası',
        'USD' => 'ABD doları',
        'EUR' => 'Euro',
    ],
    'accountTypes' => [
        'bank' => 'Banka',
        'cash' => 'Nakit',
        'credit_card' => 'Kredi kartı',
        'savings' => 'Birikim',
    ],
    'entryTypes' => [
        'expense' => 'Gider',
        'income' => 'Gelir',
    ],
    'banner' => [
        'title' => 'Defterin henüz boş',
        'body' => 'Para birimini seç, ilk hesabını aç ve ilk kaydını yaz; iki dakika sürer.',
        'action' => 'Kuruluma başla',
    ],
    'errors' => [
        'generic' => 'Kaydedilemedi. Bilgileri kontrol edip tekrar dene.',
    ],
];
