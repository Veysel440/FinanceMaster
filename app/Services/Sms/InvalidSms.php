<?php

namespace App\Services\Sms;

use RuntimeException;

/** Okunamayan SMS. Mesaj metni istisnaya konmaz (günlüğe düşmesin). */
final class InvalidSms extends RuntimeException
{
    public const INVALID_TEXT = 'invalid_text';

    public const TOO_LONG = 'too_long';

    public const EMPTY = 'empty';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
