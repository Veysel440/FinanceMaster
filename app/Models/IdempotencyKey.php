<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

final class IdempotencyKey extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Anahtarlar bu kadar saat saklanır; sonra aynı anahtar yeniden kullanılabilir. */
    public const TTL_HOURS = 24;

    protected $fillable = [
        'user_id', 'key', 'request_hash', 'status_code', 'response_body', 'completed_at',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::where('created_at', '<', now()->subHours(self::TTL_HOURS));
    }
}
