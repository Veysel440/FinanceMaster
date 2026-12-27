<?php

/*
| Telefona anlık bildirim (ADR 0083). İleti Expo'nun ücretsiz bildirim
| hizmetinden, oradan da Apple'a ya da Google'a gider; tutar ve ad içermez.
| Kapalıyken telefondaki seçenek görünmez, dışarıya istek gitmez.
*/

return [
    'enabled' => (bool) env('PUSH_ENABLED', false),

    /* Expo hesabında "Enhanced Security for Push Notifications" açıksa gerekir. */
    'access_token' => env('EXPO_ACCESS_TOKEN'),

    'send_url' => 'https://exp.host/--/api/v2/push/send',
    'receipts_url' => 'https://exp.host/--/api/v2/push/getReceipts',

    'timeout' => 10,

    /* Türkiye saatiyle bu aralıkta yazılan bildirim sabah gönderilir. */
    'quiet_from' => 22,
    'quiet_until' => 8,
];
