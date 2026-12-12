<?php

// Sınırsız çıktı: çağıranın çıktı sınırını ve belleğini sınar. Çıktı
// dosyaya gider; çağıran boyutu izler ve süreci öldürür.
stream_get_contents(STDIN);
$chunk = str_repeat('A', 65536);
while (true) {
    echo $chunk;
}
