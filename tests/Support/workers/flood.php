<?php

// Sınırsız çıktı: çağıranın çıktı sınırını sınar. Linux'ta çıktı borudan
// gelir; boru dolunca alt süreç bekler ve çağıran her 64 KB'ta sınırı
// denetler. Windows'ta Symfony Process çıktıyı geçici dosyadan, birikeni
// tek seferde okur: orada parçalar arasına kısa bekleme konur ki denetim
// çalışabilsin (yalnızca geliştirme ortamı; üretim Linux).
stream_get_contents(STDIN);
$chunk = str_repeat('A', 65536);
while (true) {
    echo $chunk;
    if (PHP_OS_FAMILY === 'Windows') {
        usleep(2000);
    }
}
