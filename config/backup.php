<?php

return [
    /*
    | Zamanlanmış günlük yedek. Kapalıyken `php artisan finance:backup` elle
    | çalıştırılabilir; zamanlayıcı yedek almaz.
    */
    'enabled' => (bool) env('BACKUP_ENABLED', false),

    /* Günlük yedeğin saati (uygulama saat diliminde, SS:DD). */
    'time' => env('BACKUP_TIME', '03:30'),

    /* Yedeklerin yazıldığı disk (config/filesystems.php). */
    'disk' => env('BACKUP_DISK', 'backups'),

    /*
    | Yedekler bu açık anahtarla şifrelenir (X25519, base64). Sunucuda yalnızca
    | açık anahtar durur; çözmek için gereken gizli anahtar sunucu dışında
    | saklanır. Sunucu ele geçirilse bile eski yedekler okunamaz.
    | Üretmek için: php artisan finance:backup:keygen --output=<dosya>
    */
    'public_key' => env('BACKUP_PUBLIC_KEY'),

    /*
    | Saklama: son N günün, son N haftanın ve son N ayın en yeni yedeği tutulur;
    | geri kalanı her başarılı yedekten sonra silinir.
    */
    'keep' => [
        'daily' => (int) env('BACKUP_KEEP_DAILY', 7),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 6),
    ],

    /* Kullanıcı dosyaları (profil fotoğrafları: storage/app/public) da yedeklensin mi? */
    'include_files' => (bool) env('BACKUP_INCLUDE_FILES', true),

    /*
    | finance:backup:check ve finance:ops:check: son tam yedek bu kadar saatten
    | eskiyse sorun sayılır (günlük yedek + 2 saat pay).
    */
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),

    /* Yedek başarısız olursa haber verilecek adres (boşsa yalnızca error_log). */
    'alert_email' => env('BACKUP_ALERT_EMAIL'),

    /* Veritabanı araçları (MySQL/MariaDB istemcisi). */
    'binaries' => [
        'dump' => env('BACKUP_DUMP_BINARY', 'mysqldump'),
        'client' => env('BACKUP_CLIENT_BINARY', 'mysql'),
        'tar' => env('BACKUP_TAR_BINARY', 'tar'),
    ],
];
