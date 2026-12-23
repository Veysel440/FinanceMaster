<?php

namespace App\Services\Import\Isolation;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Tüm ayrıştırma yuvaları dolu. 503 ve Retry-After ile döner; istemci
 * belirtilen süre sonra yeniden dener. Kullanıcının hatası değildir, bu
 * yüzden 429 değil 503.
 */
final class ParserBusy extends ServiceUnavailableHttpException
{
    public function __construct()
    {
        parent::__construct(
            (int) config('imports.retry_after_seconds', 5),
            __('Şu anda çok sayıda dosya işleniyor. Birkaç saniye sonra yeniden deneyin.'),
        );
    }
}
