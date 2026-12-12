<?php

// Girdideki "%%REPLY " satırından sonrasını olduğu gibi yanıt verir:
// çıktı doğrulamasını (biçimi bozuk yanıtlar) sınamak için.
$input = (string) stream_get_contents(STDIN);
$at = strrpos($input, '%%REPLY ');
echo $at === false ? '' : substr($input, $at + 8);
