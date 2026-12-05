<?php

return [
    /*
    | Uygulama bir ters vekil sunucunun (Caddy, Nginx, Traefik, yük dengeleyici)
    | arkasındaysa, o sunucunun adresi buraya yazılır. Yalnızca bu adreslerden
    | gelen X-Forwarded-For/Proto başlıklarına güvenilir: istemcinin gerçek IP'si
    | (hız sınırları, denetim kaydı) ve HTTPS bilgisi (güvenli çerez, HSTS)
    | doğru görünür.
    |
    | Virgülle ayrılmış IP ya da CIDR (ör. 10.0.0.0/8,172.16.0.0/12). Boşsa hiçbir
    | vekile güvenilmez; o hâlde herkes istediği X-Forwarded-For başlığını
    | gönderebilirdi ve hız sınırları atlatılabilirdi. '*' yalnızca uygulamaya
    | vekil dışında hiçbir yoldan ulaşılamıyorsa kullanılmalıdır.
    */
    'proxies' => env('TRUSTED_PROXIES'),
];
