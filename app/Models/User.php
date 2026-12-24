<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $profile_photo
 * @property string $currency
 * @property string $locale
 * @property int $budget_start_day
 * @property string $budget_start_shift
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property Carbon|null $deletion_scheduled_at Hesabın silineceği an; silme istenmediyse null.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // İki adımlı doğrulama alanları toplu atamaya kapalıdır; yalnızca TwoFactor eylemi yazar.
    protected $fillable = [
        'name', 'email', 'password', 'profile_photo', 'currency', 'locale', 'payment_reminder_days', 'spending_alerts', 'recurring_suggestions', 'inflation_notifications',
    ];

    /** Bellekteki yeni model de veritabanı varsayılanını taşır: takvim ayı (ADR 0039). */
    protected $attributes = ['budget_start_day' => 1, 'budget_start_shift' => 'none'];

    protected $hidden = [
        'password', 'remember_token', 'email_change_token',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step',
    ];

    // 'hashed' düz metni hash'ler, zaten hash'lenmiş değeri olduğu gibi bırakır.
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_change_expires_at' => 'datetime',
        'password' => 'hashed',
        'is_demo' => 'boolean',
        'payment_reminder_days' => 'integer',
        'budget_start_day' => 'integer',
        'spending_alerts' => 'boolean',
        'recurring_suggestions' => 'boolean',
        'inflation_notifications' => 'boolean',
        'muted_insights' => 'array',
        'demo_claimed_at' => 'datetime',
        'deletion_scheduled_at' => 'datetime',
        // APP_KEY ile şifrelenir: veritabanı sızsa bile gizli anahtar okunamaz.
        'two_factor_secret' => 'encrypted',
        // Kurtarma kodlarının yalnızca SHA-256 özetleri, şifreli JSON olarak.
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
        'two_factor_last_step' => 'integer',
    ];

    /** Kurulumu doğrulanmış iki adımlı doğrulama var mı? */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Parola sıfırlama bağlantısı ön yüzdeki sayfaya gider (Laravel'in
     * varsayılanı arka uçta olmayan bir rotaya bağlantı verir).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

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
