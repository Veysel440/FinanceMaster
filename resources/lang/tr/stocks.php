<?php

return [
    'title' => 'Hisseler',
    'note' => 'Borsa İstanbul hisselerini koduyla ya da adıyla bul, fiyatının nereden nereye gittiğine grafikte bak. Burada hisse alınıp satılmaz.',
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
        'chart' => 'Grafiği aç',
        'chartSr' => '(:code, TradingView, yeni sekme)',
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
    'chartNote' => 'Fiyat grafiği bizde değil, TradingView’in sayfasında açılır; oradaki fiyat gecikmeli olabilir. Yatırım tavsiyesi değildir.',
    'terms' => [
        'title' => 'Borsa kavramları',
        'note' => 'Kısa anlatım ve örnek. Yatırım tavsiyesi değildir.',
        'example' => 'Örnek:',
        'items' => [
            ['name' => 'Destek', 'text' => 'Fiyat düşerken alıcıların çoğaldığı ve düşüşün daha önce durduğu bölge. Kesin bir taban değildir, kırılabilir.', 'example' => 'Hisse üç kez 35 liraya inip yükseldiyse 35 lira destek sayılır.'],
            ['name' => 'Direnç', 'text' => 'Fiyat yükselirken satıcıların çoğaldığı ve yükselişin daha önce durduğu bölge. Aşılınca bazen yeni destek olur.', 'example' => 'Hisse 42 lirayı üç denemede geçemediyse 42 lira dirençtir.'],
            ['name' => 'Zarar durdur', 'text' => 'Kaybın büyümesin diye satmaya önceden karar verdiğin fiyat. Emri aracı kurumuna verirsin; bu uygulama emir almaz ve iletmez.', 'example' => '38 liradan aldın, 33 liraya inerse satacaksın: lot başına 5 lira kaybı göze aldın.'],
            ['name' => 'Kaldıraç', 'text' => 'Kendi parandan daha büyük tutarda işlem yapmak. Kazancı da kaybı da aynı oranda büyütür.', 'example' => '10.000 lira kendi paran, 10.000 lira kredi: hisse %20 düşerse sen %40 kaybedersin.'],
            ['name' => 'Teminat tamamlama çağrısı', 'text' => 'Krediyle alınan hisse düşünce kendi payın sınırın altına inerse aracı kurum para eklemeni ister. Eklemezsen hisseyi satabilir.', 'example' => '20.000 liralık hissenin 10.000 lirası krediyse, değer 15.000 liraya inince kendi payın %50’den %33’e düşer.'],
            ['name' => 'Açığa satış', 'text' => 'Elinde olmayan hisseyi ödünç alıp satmak, sonra geri almak. Fiyat düşerse kazandırır; yükselirse kaybın üst sınırı yoktur.', 'example' => '50 liradan açığa sattın, 60 liradan geri aldın: lot başına 10 lira kaybettin.'],
            ['name' => 'Hacim', 'text' => 'Bir günde el değiştiren hisse tutarı ya da adedi. Düşük hacimde istediğin fiyattan alıp satmak zorlaşır.', 'example' => 'Günde 1 milyon liralık işlem gören hissede 200.000 liralık satış fiyatı aşağı itebilir.'],
            ['name' => 'F/K (fiyat / kazanç)', 'text' => 'Hisse fiyatının, hisse başına yıllık net kâra oranı. Tek başına ucuz ya da pahalı demez; aynı sektördeki şirketlerle karşılaştırılır.', 'example' => 'Fiyat 40 lira, hisse başına kâr 5 lira ise F/K 8’dir.'],
            ['name' => 'PD/DD (piyasa değeri / defter değeri)', 'text' => 'Şirketin borsadaki değerinin, bilançodaki özkaynağına oranı. 1’in altı, borsanın şirkete özkaynağından az değer biçtiğini gösterir.', 'example' => 'Piyasa değeri 3 milyar, özkaynağı 2 milyar lira ise PD/DD 1,5’tir.'],
        ],
    ],
];
