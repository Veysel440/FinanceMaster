<?php

namespace App\Services\Backup\Exceptions;

use RuntimeException;

/** Yedek alınamadı, doğrulanamadı ya da geri yüklenemedi. İleti kullanıcıya gösterilebilir. */
class BackupException extends RuntimeException {}
