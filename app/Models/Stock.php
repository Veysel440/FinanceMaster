<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bir BIST hissesi; bütün kullanıcılar için ortaktır (ADR 0077). */
class Stock extends Model
{
    public const UPDATED_AT = null;

    /** Kaynaktaki geçici kodlar ("2584780D") bu biçime uymaz. */
    public const CODE = '/^[A-Z][A-Z0-9]{3,5}$/D';

    protected $fillable = ['figi', 'code', 'live_code', 'name', 'kind', 'synced_at'];

    protected $casts = ['synced_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
}
