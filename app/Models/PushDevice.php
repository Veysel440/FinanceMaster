<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Anlık bildirim isteyen bir telefon (ADR 0083).
 *
 * @property string $token Expo'nun telefona verdiği adres ("ExponentPushToken[…]").
 */
class PushDevice extends Model
{
    protected $fillable = ['user_id', 'personal_access_token_id', 'token', 'platform'];

    protected $hidden = ['token'];

    /**
     * Oturumu hâlâ geçerli olanlar: süresi dolan belirteç günde bir silinir, o
     * arada telefon giriş ekranındadır.
     *
     * @param  Builder<PushDevice>  $query
     */
    public function scopeSignedIn(Builder $query): void
    {
        $minutes = config('sanctum.expiration');
        $query->whereIn('personal_access_token_id', PersonalAccessToken::query()->select('id')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($minutes, fn ($q) => $q->where('created_at', '>', now()->subMinutes((int) $minutes))));
    }
}
