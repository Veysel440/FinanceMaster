<?php

// Önce yarım saniye bekler (test süreci görebilsin, çağıranı öldürsün),
// sonra sınırsız çıktı basar: sahipsiz kalan sürecin dosya sınırını sınar.
stream_get_contents(STDIN);
usleep(500_000);
$chunk = str_repeat('A', 65536);
while (true) {
    echo $chunk;
}
