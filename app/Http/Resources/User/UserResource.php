<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            /** Doğrulanmayı bekleyen yeni e-posta adresi; yoksa null. */
            'pending_email' => $this->pending_email,
            'profile_photo_url' => $this->profile_photo_url,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** @var 'tr'|'en' */
            'locale' => $this->locale,
            'created_at' => $this->created_at,
        ];
    }
}
