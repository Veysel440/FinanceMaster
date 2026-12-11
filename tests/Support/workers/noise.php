<?php

// Sınırsız stderr (ör. ayrıştırıcının bastığı sonsuz uyarı): çağıranın
// belleği büyümemeli; süreç öldürülür. Windows'taki bekleme için flood.php'ye bakın.
stream_get_contents(STDIN);
$line = str_repeat('W', 1023)."\n";
while (true) {
    fwrite(STDERR, $line);
    if (PHP_OS_FAMILY === 'Windows') {
        usleep(500);
    }
}
