#!/bin/bash
# MySQL kapsayıcısı ilk kez kurulurken (veri birimi boşken) bir kez çalışır.
# Geri yükleme provası için ayrı bir veritabanı açar ve uygulama kullanıcısına
# yalnızca o veritabanında yetki verir:
#   php artisan finance:backup:restore --database=<MYSQL_DATABASE>_restore_check
#
# MySQL imajı bu dosyayı çalıştırma iznine göre ya kaynak olarak okur ya da
# ayrı süreçte çalıştırır (Windows'tan bağlanan dosyalar izinli görünür);
# ikisinde de çalışır. Bağlantı yalnızca kapsayıcı içindeki sokettendir.
set -euo pipefail

restore_db="${MYSQL_DATABASE}_restore_check"
# GRANT içinde "_" joker karakterdir; kaçışlanmazsa yetki benzer adlı başka
# veritabanlarını da kapsar.
restore_db_pattern="${restore_db//_/\_}"

sql="CREATE DATABASE IF NOT EXISTS \`${restore_db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${restore_db_pattern}\`.* TO '${MYSQL_USER}'@'%';"

if declare -F docker_process_sql >/dev/null; then
    docker_process_sql --database=mysql <<<"$sql"
else
    MYSQL_PWD="${MYSQL_ROOT_PASSWORD}" mysql --protocol=socket -uroot mysql <<<"$sql"
fi
