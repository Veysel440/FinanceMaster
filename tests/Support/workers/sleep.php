<?php

// Hiç bitmeyen alt süreç: gerçek süre sınırını sınar (CPU harcamaz, deterministik).
stream_get_contents(STDIN);
sleep(300);
