<?php

// Beklenmedik ölüm: girdiyi stderr'e yazar (günlüğe düşmemeli), sonra
// kendini öldürür (Linux'ta SIGKILL; Windows'ta sıfır olmayan çıkış).
$input = (string) stream_get_contents(STDIN);
fwrite(STDERR, $input);
if (function_exists('posix_kill') && function_exists('posix_getpid')) {
    posix_kill(posix_getpid(), 9);
}
exit(137);
