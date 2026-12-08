<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * İş kuralı çakışması: istek geçerli ama kaydın durumu bu değişikliğe izin
 * vermiyor. API'de 409 ve makine için sabit bir `code` ile döner. HTTP
 * istisnası olduğu için hata günlüğüne yazılmaz (beklenen akış).
 */
class DomainConflict extends ConflictHttpException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
