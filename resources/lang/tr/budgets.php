<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'header' => [
        'title' => 'Bütçeler',
        'note' => 'Her kategori için aylık sınır. Kesik turuncu çizgi ayın geçen kısmını gösterir; mürekkep onu geçtiyse harcama hızlı gidiyor. %80 ve %100\'de bildirim gönderilir.',
    ],
    'list' => [
        'ariaLabel' => 'Bütçe listesi',
        'emptyTitle' => 'Henüz bütçe yok',
        'emptyHint' => 'Market veya eğlence gibi sık harcadığın bir kategori seç, aylık sınır koy. Sınıra yaklaşınca haber veririz.',
        'exceededTag' => 'Aşıldı',
        'nearTag' => '%80 geçti',
        'edit' => 'Düzenle',
        'editSr' => 'Düzenle: :name',
        'delete' => 'Sil',
        'deleteSr' => 'Sil: :name',
        'budgetFallback' => 'Bütçe',
        'usageLabel' => ':name kullanımı',
        'spentOfLimit' => '<ink>:spent</ink> harcandı · sınır :limit',
        'exceededBy' => ':amount aşıldı',
        'remaining' => ':amount kaldı',
        'limitOnly' => 'Sınır: :limit',
    ],
    'form' => [
        'titleEdit' => 'Bütçeyi düzelt',
        'titleNew' => 'Yeni bütçe',
        'category' => 'Kategori',
        'categoryPlaceholder' => 'Kategori seç…',
        'amount' => 'Aylık sınır (:currency)',
        'amountPlaceholder' => '0,00',
        'month' => 'Ay',
        'saving' => 'Kaydediliyor…',
        'update' => 'Güncelle',
        'create' => 'Bütçe koy',
        'cancel' => 'Vazgeç',
    ],
    'toast' => [
        'updated' => 'Bütçe güncellendi.',
        'created' => 'Bütçe eklendi.',
        'updateFailed' => 'Bütçe güncellenemedi.',
        'createFailed' => 'Bütçe eklenemedi.',
        'deleteConfirm' => 'Bu bütçeyi silmek istediğine emin misin?',
        'deleted' => 'Bütçe silindi.',
        'deleteFailed' => 'Bütçe silinemedi.',
    ],
];
