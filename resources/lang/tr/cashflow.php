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
        'start' => 'Hesaplardaki para',
        'cardDebt' => 'Kart borcu :amount; son ödeme gününde düşer.',
        'cardAfter' => 'Sonraya kalan kart borcu :amount; o da düşülünce :net.',
        'plannedIncome' => 'Beklenen gelir',
        'plannedExpense' => 'Planlanan gider',
        'variable' => 'Günlük harcama',
        'variableRange' => ':low – :high arası',
        'expectedExpense' => 'Beklenen toplam gider',
        'end' => ':date tahmini',
        'endRange' => ':low ile :high arasında',
    ],
    'noAccount' => ':currency hesabınız yok. Bu birimdeki borçlarınız sıfırdan düşülerek gösterilir: en düşük bakiye, bulmanız gereken tutardır.',
    'history' => [
        'label' => 'Kullanılan geçmiş',
        'months' => '{0} kayıt yok|[1,*] :count ay',
        'short' => '{0} Son üç tam ayda kaydınız yok, günlük harcamanız bilinmiyor. Tahminde yalnızca planlanan kalemler var; gerçek bakiye daha düşük olabilir.|[1,*] Günlük harcama :full ay yerine kayıt bulunan :count aya dayanıyor; tahmin henüz kaba.',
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
    'cards' => [
        'title' => 'Kart ödemeleri',
        'estimated' => 'tahmini',
    ],
    'items' => [
        'onCard' => 'karttan',
        'title' => 'Planlanan kalemler',
        'empty' => 'Bu dönemde planlanan düzenli işlem yok.',
        'emptyAction' => 'Düzenli işlem ekle',
        'overdue' => 'bugün işlenecek',
    ],
    'method' => [
        'title' => 'Nasıl hesaplanır?',
        'body' => 'Başlangıç, kart dışındaki aktif hesaplarınızda bugün olan paradır. Düzenli işlemler planlandıkları günde eklenir ya da düşülür. Kurala bağlı olmayan günlük harcama, son üç tam ayın günlük ortalamalarından gelir: beklenen çizgi ortanca ayı, aralık en sakin ve en yoğun ayı kullanır.',
        'card' => 'Kart harcaması yapıldığı gün değil, ekstrenin son ödeme gününde düşer. Kesim günü girilmemiş kartın borcu bugün ödenecek sayılır. Dönemden sonraya kalan kart borcu güvenli harcama payından ayrılır.',
        'irregular' => 'Düzensiz gelirler (prim, satış gibi) tahmine katılmaz; tahmin bilerek temkinlidir.',
        'limits' => 'Hiç kayıt yazılmayan ay hesaba katılmaz. Alacaklar ve arşivlenmiş hesapların düzenli işlemleri tahminde yoktur; para birimleri birbirine çevrilmez.',
    ],
    'empty' => [
        'title' => 'Tahmin için hesap gerekiyor',
        'hint' => 'Bir hesap ekleyin; bakiyesi tahminin başlangıç noktası olur.',
        'action' => 'Hesap ekle',
    ],
    'error' => 'Tahmin yüklenemedi.',
];
