<?php

// Bozuk çıktı: JSON değil; girdinin bir parçasını da içerir (günlüğe düşmemeli).
$input = (string) stream_get_contents(STDIN);
echo 'not json ', substr($input, 0, 2000);
