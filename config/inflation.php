<?php

/*
| Kişisel enflasyon (ADR 0028): resmî TÜFE verisinin kaynağı.
|
| TCMB EVDS: anahtar evds3.tcmb.gov.tr'deki profilden alınır. Tanımlı değilse
| finance:fetch-cpi hiçbir şey yapmaz; veri finance:import-cpi ile CSV'den
| yüklenir.
|
| Her grup için bir ya da daha çok seri: kod ve geçerli olduğu dönem.
| Aylık değişim yalnızca aynı serinin ardışık iki ayından hesaplanır; 2003
| bazından 2025 bazına geçişte iki seri birbirine bölünmez. 2026-01 ayının
| oranı 2025 bazı serisinin 2025-12 değeri varsa ondan, yoksa hiç hesaplanmaz
| (CSV ile tamamlanır).
|
| 2003 bazı kodları (TP.FG.J0, TP.FG.J01…J12) EVDS'nin uzun süredir kullanılan
| kodlarıdır. 2025 bazının kodları kurulumda EVDS'den doğrulanıp ortam
| değişkenleriyle girilmelidir; girilmeyen grup genel TÜFE'ye düşer.
*/

$new = fn (string $group, ?string $default = null) => env('EVDS_CPI_2025_'.strtoupper($group), $default);

$series = fn (?string $old, ?string $new) => array_values(array_filter([
    $old === null ? null : ['code' => $old, 'from' => '2004-01', 'to' => '2025-12'],
    $new === null || $new === '' ? null : ['code' => $new, 'from' => '2026-01', 'to' => null],
]));

return [
    'evds' => [
        'key' => env('EVDS_API_KEY'),
        'url' => env('EVDS_URL', 'https://evds3.tcmb.gov.tr/igmevdsms-dis/'),
        'timeout' => 15,
        // Her çalışmada geriye dönük çekilen ay sayısı (açıklanan düzeltmeler de gelsin).
        'months' => 14,
        'series' => [
            'general' => $series('TP.FG.J0', $new('general', 'TP.TUKFIY2025.GENEL')),
            'food' => $series('TP.FG.J01', $new('food')),
            'alcohol_tobacco' => $series('TP.FG.J02', $new('alcohol_tobacco')),
            'clothing' => $series('TP.FG.J03', $new('clothing')),
            'housing' => $series('TP.FG.J04', $new('housing')),
            'furnishing' => $series('TP.FG.J05', $new('furnishing')),
            'health' => $series('TP.FG.J06', $new('health')),
            'transport' => $series('TP.FG.J07', $new('transport')),
            'communication' => $series('TP.FG.J08', $new('communication')),
            'recreation' => $series('TP.FG.J09', $new('recreation')),
            'education' => $series('TP.FG.J10', $new('education')),
            'restaurants' => $series('TP.FG.J11', $new('restaurants')),
            'insurance_finance' => $series(null, $new('insurance_finance')),
            'personal_care' => $series('TP.FG.J12', $new('personal_care')),
        ],
    ],

    // Aylık bildirim: genel TÜFE'nin son ayı bundan eskiyse bildirim gitmez.
    'notify_max_age_months' => 2,
];
