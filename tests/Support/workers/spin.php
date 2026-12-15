<?php

// Çıktısız sonsuz CPU döngüsü: çağıran öldükten sonra çekirdek sınırını sınar.
stream_get_contents(STDIN);
while (true) {
    hash('sha256', 'x');
}
