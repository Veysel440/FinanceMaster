<?php

/*
|--------------------------------------------------------------------------
| SMS ile kayıt (ADR 0021)
|--------------------------------------------------------------------------
|
| Banka SMS'lerini okuyan sözlük ve karar tablosu. Bütün ifadeler
| sadeleştirilmiş biçimde yazılır: küçük harf, Türkçe harfler sade
| karşılığında (ı/i → i, ş → s, ğ → g, ü → u, ö → o, ç → c). Çok kelimeli
| ifadeler desteklenir; en uzun eşleşme kazanır.
|
| Bu listeler bankaların yaygın SMS dilinden derlendi; gerçek SMS'lerle
| doğrulanmadı. Kullanıcı bir SMS'i düzeltip kaydettiğinde kalıp öğrenilir
| ve aynı bankanın sonraki SMS'leri tahminsiz okunur.
|
*/

return [

    /** Tarihi olmayan SMS'te "bugün" ve yılı olmayan tarihte yıl bu saat dilimine göre bulunur. */
    'timezone' => env('SMS_TIMEZONE', 'Europe/Istanbul'),

    /**
     * Kesin sınıflar: bu ifadelerden biri geçerse puanlamaya bakılmaz.
     * Sıra önceliktir: doğrulama kodu her şeyin önündedir.
     *
     * - otp: doğrulama kodu. Reddedilir, hiçbir yere yazılmaz.
     * - declined: gerçekleşmeyen işlem. Yok sayılır.
     * - reversal: provizyon ya da harcama iptali. Eşleşen kaydı silmek önerilir.
     * - card_payment: kart borcu ödemesi. Yok sayılır (hesaplar arası para hareketi).
     * - cash_withdrawal: ATM'den para çekme, nakit avans. Yok sayılır.
     */
    'hard' => [
        'otp' => [
            'sifre', 'sifreniz', 'sifresi', 'dogrulama kodu', 'dogrulama kodunuz', 'onay kodu', 'onay kodunuz',
            'guvenlik kodu', 'guvenlik kodunuz', 'tek kullanimlik', 'otp', '3d secure', '3d sifre', 'kodunuz',
            'giris kodu', 'aktivasyon kodu',
        ],
        'declined' => [
            'yetersiz', 'reddedildi', 'reddedilmistir', 'gerceklestirilemedi', 'gerceklestirilememistir',
            'gerceklesemedi', 'basarisiz', 'onaylanmadi', 'onaylanmamistir', 'yapilamadi', 'yapilamamistir',
        ],
        'reversal' => [
            'iptal edildi', 'iptal edilmistir', 'iptal edilmisti', 'provizyon iptal', 'provizyon iptali',
            'iptal islemi', 'islem iptali', 'iptal oldu',
        ],
        'card_payment' => [
            'kart borcu', 'kart borcunuz', 'kart borcunuza', 'kredi karti odemesi', 'kredi karti odemeniz',
            'kart odemesi', 'kart odemeniz', 'borc odemesi', 'borc odemeniz', 'ekstre borcu', 'ekstre borcunuza',
            'karta odeme', 'kartiniza odeme',
        ],
        'cash_withdrawal' => [
            'nakit cekim', 'nakit cekimi', 'nakit avans', 'atm', 'atmden', 'para cekme', 'para cekimi',
            'para cekim',
        ],
    ],

    /**
     * Puanlı sınıflar: geçen ifadelerin ağırlıkları toplanır, en yüksek
     * puanlı sınıf seçilir. Eşitlikte güvenli taraf kazanır: bilgi > belirsiz.
     */
    'scored' => [
        'purchase' => [
            'harcama' => 3, 'harcamaniz' => 3, 'harcamasi' => 3, 'alisveris' => 3, 'alisverisiniz' => 3,
            'alisverisi' => 3, 'satin alma' => 3, 'isyerinde' => 2, 'isyerinden' => 2, 'isyeri' => 1,
            'pos' => 1, 'temassiz' => 1, 'harcama yapilmistir' => 4, 'harcama yapildi' => 4,
        ],
        'refund' => [
            'iade' => 4, 'iadesi' => 4, 'iade edildi' => 5, 'iade edilmistir' => 5, 'iadeniz' => 4,
        ],
        'incoming' => [
            'yatirildi' => 3, 'yatirilmistir' => 3, 'gelen eft' => 4, 'gelen havale' => 4, 'gelen fast' => 4,
            'hesabiniza' => 2, 'alacak' => 2, 'maas' => 3, 'maasiniz' => 3, 'gonderdi' => 2,
            'tarafindan' => 1, 'para geldi' => 3, 'aktarildi' => 1,
        ],
        'outgoing' => [
            'giden eft' => 4, 'giden havale' => 4, 'giden fast' => 4, 'hesabinizdan' => 2, 'gonderildi' => 2,
            'gonderilmistir' => 2, 'borclandirildi' => 3, 'borclandirilmistir' => 3, 'otomatik odeme' => 3,
            'fatura odemesi' => 3, 'faturaniz odendi' => 3, 'odendi' => 1, 'odeme' => 1, 'odemesi' => 1,
            'cekildi' => 2, 'tahsil edildi' => 3, 'tahsil edilmistir' => 3,
        ],
        'info' => [
            'kampanya' => 3, 'kampanyasi' => 3, 'firsat' => 2, 'puan kazandiniz' => 3, 'kazandiniz' => 2,
            'tebrikler' => 2, 'son odeme tarihi' => 4, 'ekstreniz' => 4, 'hesap ozeti' => 4,
            'hesap ozetiniz' => 4, 'asgari odeme' => 3, 'bilgilendirme' => 1, 'hatirlatma' => 2,
            'hatirlatiriz' => 2, 'duyuru' => 2,
        ],
    ],

    /**
     * Önünde (en çok 3 kelime) ya da hemen arkasında bu ifadeler geçen tutar
     * işlem tutarı sayılmaz: bakiye, limit, borç, puan, ücret.
     */
    'amount_context' => [
        'bakiye', 'bakiyeniz', 'bakiyesi', 'kullanilabilir', 'limit', 'limitiniz', 'limiti', 'kalan',
        'asgari', 'toplam borc', 'toplam borcunuz', 'donem borcu', 'donem borcunuz', 'guncel borc',
        'guncel borcunuz', 'puan', 'puaniniz', 'bonus', 'ucret', 'ucreti', 'masraf', 'masrafi',
        'komisyon', 'faiz',
    ],

    /** Taksit: "3 taksit", "3 taksitli", "taksit sayisi: 3". */
    'installment' => ['taksit', 'taksitli', 'taksitle', 'taksit sayisi'],

    /** "1234 ile biten kart": önceki dört hane kartın son haneleridir. */
    'card_suffix' => ['ile biten', 'ile sonlanan', 'sonlu', 'ile biten kartiniz', 'ile biten kartinizla'],

    /** Bunlardan sonraki birkaç kelime kişi adıdır; işyeri adı sayılmaz, kalıpta saklanmaz. */
    'name_lead' => ['sayin', 'degerli musterimiz', 'sevgili'],

    /** SMS'in alt bilgisi: buradan sonrası okunmaz (reklam, abonelik iptali, MERSİS). */
    'terminator' => [
        'mersis', 'ret yaz', 'ret yazip', 'ret yazin', 'iptal icin', 'sms almak istemiyorsaniz',
        'detayli bilgi', 'bilgi icin',
    ],

    /** İşyeri adı olamayan sabit kelimeler (banka adları, SMS kalıbının dolgu kelimeleri). */
    'stop' => [
        'musterimiz', 'degerli', 'kartinizla', 'kartiniz', 'kartinizdan', 'kartinizin', 'kartina', 'karti',
        'kart', 'kredi', 'banka', 'bankasi', 'bankamatik', 'debit', 'ile', 'tarihinde', 'tarihli', 'tarih',
        'saat', 'saatinde', 'tutarinda', 'tutarli', 'tutar', 'tutari', 'islem', 'isleminiz', 'islemi',
        'yapilmistir', 'yapildi', 'yapilan', 'gerceklesmistir', 'gerceklesti', 'gerceklestirilmistir',
        'bilginize', 'icin', 'no', 'nolu', 'numarali', 'ref', 'referans', 'hesap', 'hesabiniz', 've',
        'olan', 'adet', 'tek', 'cekim', 'pesin', 'dir', 'tir', 'dur', 'tur', 'iyi', 'gunler', 'dileriz',
        'tesekkur', 'ederiz', 'detay', 'www', 'com', 'mobil', 'internet', 'sube', 'subesi', 'hizmet',
        'merkezi', 'sms', 'mesaj', 'bilgi', 'sonu', 'nedeniyle', 'uzerinden', 'size', 'sizin', 'adina',
        'adiniza', 'tarafiniza', 'hesabinizda', 'kartinizda', 'bugun', 'dun', 'itibariyla', 'itibari',
        'yurtici', 'yurtdisi', 'online', 'sanal', 'provizyon', 'tl', 'try', 'adli', 'kisiye', 'kisi',
        'kisiden', 'alici', 'gonderen', 'aciklama', 'faturaniz', 'faturanizin', 'fatura', 'talimatinizla',
        'talimati', 'talimatiniz', 'isyerindeki', 'tutarindaki', 'alinmistir', 'alindi', 'yaptiniz',
        'gerceklestirdiniz', 'kesilmistir', 'kodu', 'kimseyle', 'paylasmayin', 'tarafinizdan',
        'gelmistir', 'gelmis', 'geldi', 'aktarilmistir', 'iletilmistir', 'gonderilmis', 'odenmistir',
        'odendi', 'tahsil', 'edilmistir', 'edildi',
        // Banka ve kart programı adları (tek kelimelik genel sözcükler bilerek yok: "is", "turk").
        'garanti', 'bbva', 'akbank', 'isbank', 'is bankasi', 'ziraat', 'ziraat bankasi', 'yapi kredi',
        'ykb', 'worldcard', 'qnb', 'finansbank', 'enpara', 'denizbank', 'halkbank', 'vakifbank', 'teb',
        'ing', 'hsbc', 'kuveyt turk', 'albaraka', 'papara', 'odeabank', 'fibabanka', 'sekerbank',
        'anadolubank', 'axess', 'maximum', 'paraf', 'cardfinans', 'bankkart', 'advantage', 'bonus card',
    ],

    /** Para birimi kelimeleri ve simgeleri → ISO 4217. */
    'currencies' => [
        'tl' => 'TRY', 'try' => 'TRY', 'ytl' => 'TRY', 'lira' => 'TRY', '₺' => 'TRY',
        'usd' => 'USD', 'dolar' => 'USD', '$' => 'USD',
        'eur' => 'EUR', 'euro' => 'EUR', 'avro' => 'EUR', '€' => 'EUR',
        'gbp' => 'GBP', 'sterlin' => 'GBP', '£' => 'GBP',
    ],
];
