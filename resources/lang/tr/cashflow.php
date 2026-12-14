<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'title' => 'Nakit akışı',
    'note' => 'Düzenli gelir ve giderlerinizle son aylardaki harcama alışkanlığınızdan bakiyenizin önümüzdeki günlerde nasıl seyredeceğini tahmin eder.',
    'range' => [
        'label' => 'Tahmin süresi',
        'days' => ':days gün',
    ],
    'currency' => 'Para birimi',
    'summary' => [
        'start' => 'Bugünkü bakiye',
        'plannedIncome' => 'Beklenen gelir',
        'plannedExpense' => 'Beklenen gider',
        'variable' => 'Günlük harcama',
        'variableRange' => ':low – :high arası',
        'end' => ':date tahmini',
        'endRange' => ':low ile :high arasında',
    ],
    'warning' => [
        'negative' => 'Bakiyeniz :date civarında eksiye düşebilir: beklenen en düşük bakiye :amount.',
        'low' => 'En düşük nokta :date: :amount.',
    ],
    'chart' => [
        'title' => 'Bakiye tahmini',
        'expected' => 'Beklenen',
        'band' => 'Olası aralık',
        'zero' => 'Sıfır',
        'today' => 'Bugün',
        'caption' => 'Haftalık bakiye tahmini',
        'date' => 'Tarih',
        'low' => 'Kötümser',
        'high' => 'İyimser',
        'tooltip' => ':low – :high',
        'planned' => 'Planlanan kalem',
    ],
    'items' => [
        'title' => 'Planlanan kalemler',
        'empty' => 'Bu dönemde planlanan düzenli işlem yok.',
        'emptyAction' => 'Düzenli işlem ekle',
        'overdue' => 'bugün işlenecek',
    ],
    'method' => [
        'title' => 'Nasıl hesaplanır?',
        'body' => 'Başlangıç, aktif hesaplarınızın bugünkü toplam bakiyesidir. Düzenli işlemler planlandıkları günde eklenir ya da düşülür. Kurala bağlı olmayan günlük harcama, son üç tam ayın günlük ortalamalarından gelir: beklenen çizgi ortanca ayı, aralık en sakin ve en yoğun ayı kullanır.',
        'irregular' => 'Düzensiz gelirler (prim, satış gibi) tahmine katılmaz; tahmin bilerek temkinlidir.',
    ],
    'empty' => [
        'title' => 'Tahmin için hesap gerekiyor',
        'hint' => 'Bir hesap ekleyin; bakiyesi tahminin başlangıç noktası olur.',
        'action' => 'Hesap ekle',
    ],
    'error' => 'Tahmin yüklenemedi.',
];
