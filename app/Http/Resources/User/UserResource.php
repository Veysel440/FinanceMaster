<?php

namespace App\Http\Resources\User;

use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'email'      => $this->email,
            'profile_photo_url' => $this->profile_photo_url,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency'   => $this->currency,
            /** @var 'tr'|'en' */
            'locale'     => $this->locale,
            'created_at' => $this->created_at,
        ];
    }
}
