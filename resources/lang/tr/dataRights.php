<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'title' => 'Verilerin ve hesabın',
    'password' => 'Mevcut şifre',
    'cancel' => 'Vazgeç',
    'export' => [
        'title' => 'Verilerimi indir',
        'intro' => 'Hesaplar, işlemler, transferler, düzenli ödemeler, bütçeler, hedefler, bildirimler ve denetim kaydı tek bir JSON dosyasında. Tutarlar kuruşu kuruşuna, para birimiyle birlikte yazılır; başka bir uygulamaya taşıyabilirsin.',
        'start' => 'Verilerimi indir',
        'submit' => 'İndir',
        'preparing' => 'Hazırlanıyor…',
        'done' => 'Verilerin indirildi.',
        'failed' => 'Veriler indirilemedi.',
    ],
    'delete' => [
        'title' => 'Hesabı sil',
        'intro' => 'Hesabın ve bütün verilerin kalıcı olarak silinir. Silmeden önce bir bekleme süresi vardır; bu sürede fikrini değiştirebilirsin.',
        'start' => 'Hesabımı silmek istiyorum',
        'what' => 'Hesapların, işlemlerin, bütçelerin, hedeflerin, bildirimlerin ve denetim kaydın kalıcı olarak silinir; geri getirilemez.',
        'grace' => 'Silme hemen olmaz; bir bekleme süresinin sonunda gerçekleşir. Kesin tarih istekten sonra gösterilir ve e-posta adresine de gönderilir. Bu sürede giriş yapıp iptal edebilirsin.',
        'exportFirst' => 'Silmeden önce verilerini indirmeni öneririz.',
        'code' => 'Doğrulama kodu ya da kurtarma kodu',
        'confirmLabel' => 'Onaylamak için e-posta adresini yaz: <b>:email</b>',
        'confirmMismatch' => 'Yazdığın adres hesabının adresiyle aynı değil.',
        'submit' => 'Hesabımı sil',
        'submitting' => 'İşleniyor…',
        'scheduled' => 'Hesabın :date tarihinde silinecek. O zamana kadar iptal edebilirsin.',
        'failed' => 'Silme isteği gönderilemedi.',
        'pending' => 'Hesabın :date tarihinde kalıcı olarak silinecek. Vazgeçtiysen iptal edebilirsin.',
    ],
    'banner' => [
        'title' => 'Hesabın silinecek.',
        'body' => ':date tarihinde hesabın ve bütün verilerin kalıcı olarak silinecek.',
        'cancel' => 'Silmeyi iptal et',
        'cancelling' => 'İptal ediliyor…',
        'cancelled' => 'Hesap silme iptal edildi.',
        'cancelFailed' => 'İptal edilemedi.',
    ],
];
