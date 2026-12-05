<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $profile_photo
 * @property string $currency
 * @property string $locale
 */
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'profile_photo', 'currency', 'locale',
    ];

    protected $hidden = [
        'password', 'remember_token', 'email_change_token',
    ];

    // 'hashed' düz metni hash'ler, zaten hash'lenmiş değeri olduğu gibi bırakır.
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_change_expires_at' => 'datetime',
        'password' => 'hashed',
        'is_demo' => 'boolean',
    ];

    /**
     * Demo hesaplarının adresi gerçek değildir (.invalid): e-posta kanalı bu
     * hesaplara hiç ileti göndermez. Uygulama içi bildirimler çalışmaya devam eder.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->is_demo ? null : $this->email;
    }

    public function getProfilePhotoUrlAttribute(): ?string
    {
        return $this->profile_photo
            ? url('storage/'.$this->profile_photo)
            : null;
    }

    /** @return HasMany<Account, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<Category, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /** @return HasMany<Budget, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /** @return HasMany<Goal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }
}
