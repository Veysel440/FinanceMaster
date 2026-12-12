<?php

// GHSA-2fjp-6r8q-fg35 benzeri sonsuz özyineleme: ayrıştırıcıda aynı tür
// bir hata yeniden ortaya çıkarsa alt süreç ölür, web süreci değil.
stream_get_contents(STDIN);
function descend(array $frame): array
{
    return descend([$frame, str_repeat('y', 256)]);
}
descend([]);
