<?php

return [
    'title' => 'Hisseler',
    'note' => 'Borsa İstanbul hisselerini koduyla ya da adıyla bul.',
    'search' => [
        'label' => 'Hisse ara',
        'placeholder' => 'THYAO ya da şişecam',
        'submit' => 'Ara',
        'clear' => 'Temizle',
    ],
    'list' => [
        'all' => 'Bütün hisseler',
        'results' => 'Bulunanlar',
        'count' => ':count hisse',
        'nameless' => 'Adı henüz listede yok',
        'price' => 'Fiyatı gör',
        'priceSr' => '(:code, TradingView, yeni sekme)',
    ],
    'none' => [
        'title' => '“:query” bulunamadı',
        'hint' => 'Adlar kısaltılmış olabilir. Hissenin kodunu ya da adının ilk kelimesini dene.',
    ],
    'add' => [
        'text' => ':code listede yok. Yeni halka arz olduysa kodunu ekleyebilirsin; adı, liste yenilenince gelir.',
        'submit' => ':code kodunu ekle',
        'done' => ':code eklendi.',
        'exists' => ':code zaten listede.',
        'limit' => 'Bugün ekleyebileceğin kadar kod ekledin. Yarın yeniden dene.',
        'invalid' => 'Hisse kodu harfle başlar, 4-6 harf ya da rakamdır.',
    ],
    'pending' => 'Hisse listesi henüz alınmadı; bir saat içinde burada olur.',
    'synced' => 'Liste :date tarihinde OpenFIGI’den alındı.',
    'priceNote' => 'Fiyatlar burada gösterilmez; “Fiyatı gör” TradingView’in sayfasını açar, oradaki fiyat gecikmeli olabilir.',
];
