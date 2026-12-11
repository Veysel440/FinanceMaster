<?php

// Belleği dolduran alt süreç (memory_limit'e takılır).
stream_get_contents(STDIN);
$hold = [];
while (true) {
    $hold[] = str_repeat('x', 1024 * 1024);
}
