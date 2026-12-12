<?php

// Alt sürecin ortamını ve yetkilerini bildirir: ortam değişkeni adları,
// izinli dizinlerin dışındaki dosyaların okunabilirliği ve kapatılmış işlevler.
$root = dirname(__DIR__, 3);
echo json_encode([
    'env' => array_keys(getenv()),
    'server_env' => array_values(array_filter(array_keys($_SERVER), fn ($k) => is_string($k) && strtoupper($k) === $k)),
    'composer_json' => @file_get_contents($root.'/composer.json') !== false,
    'storage' => @scandir($root.'/storage') !== false,
    'vendor' => is_file($root.'/vendor/autoload.php'),
    'functions' => array_values(array_filter(['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'putenv'], 'function_exists')),
    'url_fopen' => (bool) ini_get('allow_url_fopen'),
    'open_basedir' => (string) ini_get('open_basedir'),
]);
