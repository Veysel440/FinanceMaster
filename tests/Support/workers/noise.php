<?php

// Sınırsız stderr (ör. ayrıştırıcının bastığı sonsuz uyarı): çağıranın
// belleği büyümemeli; süreç öldürülür.
stream_get_contents(STDIN);
$line = str_repeat('W', 1023)."\n";
while (true) {
    fwrite(STDERR, $line);
}
