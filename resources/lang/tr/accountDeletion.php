<?php

// Herkese açık hesap silme sayfası. Menü adları common.php ve dataRights.php'deki adlarla aynı kalmalıdır.

return [
    'title' => 'Hesabını sil',
    'intro' => 'Finance Master hesabını ve içindeki bütün verileri istediğin zaman silebilirsin. İstekten sonra :days gün beklenir; bu sürede giriş yapıp vazgeçebilirsin.',
    'start' => 'Giriş yap ve sil',
    'web' => [
        'title' => 'Web sitesinden',
        'items' => [
            'Giriş yap ve Profil sayfasını aç.',
            '“Verilerin ve hesabın” bölümünde “Hesabımı silmek istiyorum”a dokun.',
            'Şifreni ve e-posta adresini yaz, “Hesabımı sil”e dokun. İki adımlı doğrulama açıksa kod da istenir.',
        ],
    ],
    'phone' => [
        'title' => 'Telefon uygulamasından',
        'items' => [
            'Menü sekmesinde Ayarlar’ı aç, “Verilerin ve hesabın”a dokun.',
            '“Hesabımı silmek istiyorum”a dokun, aynı bilgileri yazıp onayla.',
        ],
    ],
    'deleted' => [
        'title' => 'Ne silinir?',
        'items' => [
            'Adın, e-posta adresin, şifren, profil fotoğrafın ve tercihlerin.',
            'Bütün finansal kayıtların: hesaplar, işlemler, bütçeler, hedefler, borçlar, varlıklar, projeler ve senaryolar.',
            'Bildirimlerin, açık oturumların, telefonunun bildirim adresi ve hesabının değişiklik geçmişi.',
            'Hesabını kapatmadan yalnızca bazı kayıtları silmek istersen onları kendi sayfalarından tek tek silebilirsin.',
        ],
    ],
    'kept' => [
        'title' => 'Ne, ne kadar süre daha kalır?',
        'items' => [
            'Sunucu günlükleri en fazla 90 gün: IP adresi, tarayıcı bilgisi, kullanıcı numarası ve giriş olaylarında e-posta adresi bulunabilir. Tutar ve açıklama yazılmaz.',
            'Yedekleme açıksa şifreli yedekler en fazla :months ay. Bir yedek geri yüklenirse silinmiş hesap yeniden silinir.',
        ],
    ],
    'help' => [
        'title' => 'Hesabına giremiyor musun?',
        'body' => 'Şifreni giriş sayfasındaki “Şifremi unuttum” bağlantısıyla yenileyebilirsin. E-posta adresine de ulaşamıyorsan silme isteği için veri sorumlusuna yaz.',
    ],
];
