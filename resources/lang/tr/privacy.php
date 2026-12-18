<?php

// next-intl iletilerinden çevrildi; çoğullar trans_choice biçiminde.

return [
    'metaTitle' => 'Gizlilik bildirimi',
    'title' => 'Gizlilik bildirimi',
    'updated' => 'Son güncelleme: 5 Aralık 2026',
    'intro' => 'FinanceMaster kişisel finans kayıtlarını tutman için bir uygulamadır. Bu bildirim, 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) kapsamında hangi verilerini neden işlediğimizi, ne kadar sakladığımızı ve haklarını nasıl kullanabileceğini anlatır.',
    'back' => 'Geri dön',
    'toc' => 'Bu sayfada',
    'sections' => [
        'collect' => [
            'title' => 'Hangi verileri işliyoruz?',
            'items' => [
                'Hesap bilgileri: adın, e-posta adresin, dil ve para birimi tercihin. Parolan yalnızca tek yönlü özeti (bcrypt) olarak saklanır; parolanın kendisini kimse göremez.',
                'İsteğe bağlı profil fotoğrafın.',
                'Girdiğin finansal kayıtlar: hesaplar, işlemler, transferler, bütçeler, hedefler, kategoriler, düzenli ödemeler, elle yazdığın varlık ve borçlar, kredilerin, borç alıp verdiğin kişiler için yazdığın adlar ve tutarlar (bu kişilere hiçbir şey gönderilmez), banka bakiyesi karşılaştırmaların, denediğin senaryolar. İçe aktardığın banka ekstresi dosyası diske yazılmaz; yalnızca onayladığın işlemler kaydedilir.',
                'İki adımlı doğrulamayı açtıysan: şifrelenmiş doğrulama anahtarı ve kurtarma kodlarının özetleri.',
                'Güvenlik kayıtları: açık oturumların (IP adresi ve tarayıcı bilgisiyle) ve hesabında yapılan değişikliklerin geçmişi (ne, ne zaman, hangi IP adresinden).',
                'Uygulama içi bildirimlerin (bütçe uyarıları, aylık özet).',
            ],
        ],
        'purpose' => [
            'title' => 'Neden işliyoruz?',
            'items' => [
                'Hizmeti sunmak için: kayıtlarını saklamak, raporlarını ve bütçe uyarılarını hesaplamak (KVKK m. 5/2-c, sözleşmenin kurulması ve ifası).',
                'Hesabını korumak için: giriş denemelerini sınırlamak, şüpheli değişikliklerde sana e-posta göndermek ve kimin neyi değiştirdiğini kaydetmek (KVKK m. 5/2-f, meşru menfaat).',
                'Verilerin reklam, profil çıkarma ya da satış amacıyla kullanılmaz.',
            ],
        ],
        'retention' => [
            'title' => 'Ne kadar saklıyoruz?',
            'items' => [
                'Hesap verilerin: hesabın açık olduğu sürece.',
                'Hesabını silmek istersen 7 gün beklenir; bu sürede vazgeçebilirsin. Süre dolunca bütün kayıtların ve profil fotoğrafın kalıcı olarak silinir.',
                'Sunucu günlükleri: API istekleri 14 gün, giriş ve kayıt olayları 30 gün, hata kayıtları 30 gün, finansal işlem kayıtları 90 gün tutulur ve süre dolunca kendiliğinden silinir. Parolalar, doğrulama kodları ve belirteçler günlüklere yazılmaz. Hesabın silindiğinde de bu dosyalar sürelerinin sonuna kadar kalır.',
                'Yedekler: veritabanının şifreli yedekleri en fazla 6 ay saklanır. Silinen bir hesap bu süre içinde yedeklerde kalabilir; bir yedek geri yüklenirse o hesap yeniden silinir.',
                'Demo hesapları ve içindeki bütün veriler 24 saat sonra silinir.',
            ],
        ],
        'sharing' => [
            'title' => 'Kimlerle paylaşıyoruz?',
            'items' => [
                'E-posta gönderim hizmeti: yalnızca e-posta adresin ve sana gönderilen e-postanın içeriği (ör. şifre sıfırlama bağlantısı).',
                'Parola sızıntı denetimi (Have I Been Pwned): kayıt olurken ya da parolanı değiştirirken parolanın SHA-1 özetinin yalnızca ilk 5 karakteri gönderilir. Parolan, özetin tamamı ya da kimliğin gönderilmez; istek seninle ilişkilendirilemez.',
                'Barındırma sağlayıcısı: uygulamanın çalıştığı sunucular.',
                'Kanunen zorunlu olduğunda yetkili kurum ve kuruluşlar.',
                'Sayfalarda reklam, analiz ya da başka bir üçüncü taraf izleme kodu yoktur.',
            ],
        ],
        'cookies' => [
            'title' => 'Çerezler ve tarayıcı depolaması',
            'items' => [
                'Yalnızca uygulamanın çalışması için zorunlu iki çerez kullanılır: oturum çerezi (JavaScript erişemez) ve XSRF-TOKEN (başka sitelerin senin adına istek göndermesini engeller).',
                'Tema, dil ve tutarları gizleme tercihlerin yalnızca tarayıcında saklanır. Oturum açtıysan dil tercihin hesabına da kaydedilir.',
                'İzleme ya da reklam çerezi olmadığı için ayrıca çerez onayı istenmez.',
            ],
        ],
        'security' => [
            'title' => 'Verilerini nasıl koruyoruz?',
            'items' => [
                'Bağlantılar HTTPS ile şifrelenir; parolalar özet olarak saklanır; isteğe bağlı iki adımlı doğrulama vardır.',
                'Her kullanıcı yalnızca kendi kayıtlarına erişebilir; bu kural her istekte sunucuda denetlenir.',
                'Yedekler sunucuda bulunmayan bir anahtarla şifrelenir; sunucu ya da yedek deposu ele geçirilse bile okunamaz.',
            ],
        ],
        'rights' => [
            'title' => 'Hakların',
            'items' => [
                'KVKK m. 11 uyarınca verilerinin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltilmesini ya da silinmesini isteme, aktarıldığı üçüncü kişileri bilme, itiraz etme ve zararın giderilmesini isteme haklarına sahipsin.',
                'Bu hakların çoğunu uygulamanın içinden hemen kullanabilirsin: Profil sayfasında bilgilerini düzeltebilir, bütün verilerini tek bir JSON dosyası olarak indirebilir ve hesabını silebilirsin.',
                'Uygulamanın içinden yapamadığın bir talep için aşağıdaki iletişim adresine yazabilirsin; başvurun en geç 30 gün içinde yanıtlanır.',
            ],
        ],
    ],
    'contact' => [
        'title' => 'İletişim',
        'withEmail' => 'Veri sorumlusuna ulaşmak için:',
        'withoutEmail' => 'Bu kurulum için ayrı bir iletişim adresi tanımlanmamış. Haklarını Profil sayfasındaki araçlarla doğrudan kullanabilirsin.',
    ],
    'link' => 'Gizlilik bildirimi',
    'registerNote' => 'Kişisel verilerinin nasıl işlendiğini <link>gizlilik bildiriminde</link> okuyabilirsin.',
];
