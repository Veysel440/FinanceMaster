<?php

/*
| Kişisel enflasyon (ADR 0028): resmî TÜFE verisinin kaynağı.
|
| TCMB EVDS: anahtar evds3.tcmb.gov.tr'deki profilden ücretsiz alınır.
| Tanımlı değilse finance:fetch-cpi hiçbir şey yapmaz; veri
| finance:import-cpi ile CSV'den yüklenir.
|
| Kodlar EVDS'nin "Tüketici Fiyat Endeksi (2025=100)" veri grubundadır
| (bie_tukfiy2025); TÜİK bu serileri 2005-01'e kadar geriye zincirlemiştir.
| 2003 bazının grup kodları (TP.FG.J0…) EVDS'de artık veri döndürmez.
|
| Bir grup birden çok seriyle de tanımlanabilir (kod ve geçerli olduğu
| dönem); aylık değişim yalnızca aynı serinin ardışık iki ayından
| hesaplandığı için gelecekteki bir baz değişiminde seriler birbirine
| bölünmez.
*/

$series = fn (string $code) => [['code' => 'TP.TUKFIY2025.'.$code, 'from' => '2005-01', 'to' => null]];

return [
    'evds' => [
        'key' => env('EVDS_API_KEY'),
        'url' => env('EVDS_URL', 'https://evds3.tcmb.gov.tr/igmevdsms-dis/'),
        'timeout' => 15,
        // Her çalışmada geriye dönük çekilen ay sayısı. Kira tavanı (ADR 0085) son yenilemeden önceki 24 aya bakar;
        // yenileme en çok 9 ay önce olabilir.
        'months' => 36,
        'series' => [
            'general' => $series('GENEL'),
            'food' => $series('01'),
            'alcohol_tobacco' => $series('02'),
            'clothing' => $series('03'),
            'housing' => $series('04'),
            'furnishing' => $series('05'),
            'health' => $series('06'),
            'transport' => $series('07'),
            'communication' => $series('08'),
            'recreation' => $series('09'),
            'education' => $series('10'),
            'restaurants' => $series('11'),
            'insurance_finance' => $series('12'),
            'personal_care' => $series('13'),
        ],
    ],

    // Aylık bildirim: genel TÜFE'nin son ayı bundan eskiyse bildirim gitmez.
    'notify_max_age_months' => 2,
];
