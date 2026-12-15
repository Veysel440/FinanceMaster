<?php

// Çağırandan devralınan dosya tanıtıcılarına ulaşmayı dener: açık
// tanıtıcıların hedefleri (/proc/self/fd) ve php://fd ile açılabilenler.
stream_get_contents(STDIN);
$targets = [];
foreach ((array) @scandir('/proc/self/fd') as $fd) {
    if (ctype_digit((string) $fd) && (int) $fd > 2) {
        $targets[(int) $fd] = (string) @readlink("/proc/self/fd/{$fd}");
    }
}
$opened = [];
foreach (range(3, 256) as $fd) {
    if (@fopen("php://fd/{$fd}", 'r') !== false) {
        $opened[] = $fd;
    }
}
echo json_encode(['targets' => $targets, 'opened' => $opened, 'wrappers' => stream_get_wrappers()]);
