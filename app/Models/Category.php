<?php

namespace App\Models;

use App\Support\SharedReads;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    /** Kredi faizinin yazıldığı kategori; adı ve dili değişse de bulunur. */
    public const LOAN_INTEREST = 'loan_interest';

    /** Vadeli hesabın getirisinin yazıldığı kategori (ADR 0096). */
    public const DEPOSIT_INTEREST = 'deposit_interest';

    /** Hesaptan verilen zekât, fitre ve sadakanın yazıldığı kategori (ADR 0103). */
    public const ZAKAT = 'zakat';

    protected $fillable = [
        'user_id', 'name', 'is_default', 'system_key',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<Budget, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /**
     * Kayıtlara kategorilerini bağlar; ortak okumada kategoriler bir kez okunur.
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $models  category ilişkisi olan kayıtlar.
     * @return Collection<int, TModel>
     */
    public static function attachTo(int $userId, Collection $models): Collection
    {
        $visible = self::visibleTo($userId);
        foreach ($models as $model) {
            if (isset($visible[$model->getAttribute('category_id')])) {
                $model->setRelation('category', $visible[$model->getAttribute('category_id')]);
            }
        }

        return $models->loadMissing('category');
    }

    /**
     * Kategori adları. Ortak okumada bütün kategoriler zaten yüklüdür; ayrıca sorulmaz.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function namesFor(int $userId, array $ids): array
    {
        return match (true) {
            $ids === [] => [],
            SharedReads::active() => self::visibleTo($userId)->only($ids)->pluck('name', 'id')->all(),
            default => self::whereIn('id', $ids)->pluck('name', 'id')->all(),
        };
    }

    /** @return Collection<int, Category> Kimliğine göre; ortak okumada bir kez okunur. */
    private static function visibleTo(int $userId): Collection
    {
        return SharedReads::get('categories:'.$userId, fn () => self::where('user_id', $userId)->orWhere('is_default', true)->get()->keyBy('id'));
    }
}
