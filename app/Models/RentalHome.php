<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Konut olarak kiraya verilen ev (ADR 0091). Kira burada tutulmaz; bağlı düzenli gelirin ya da
 * kategorinin kayıtlarından okunur, kullanıcı isterse yılın toplamını kendi yazar.
 *
 * @property int $user_id
 * @property string $name
 * @property int|null $recurring_rule_id
 * @property int|null $category_id Kural seçilmediyse okunacak gelir kategorisi.
 * @property int $share_part Kaydedilen kiranın kullanıcıya ait payı: share_part / share_whole.
 * @property int $share_whole
 */
class RentalHome extends Model
{
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'name', 'recurring_rule_id', 'category_id', 'share_part', 'share_whole'];

    protected $casts = ['recurring_rule_id' => 'integer', 'category_id' => 'integer', 'share_part' => 'integer', 'share_whole' => 'integer'];

    /** @return HasMany<RentalHomeTotal, $this> */
    public function totals(): HasMany
    {
        return $this->hasMany(RentalHomeTotal::class)->orderBy('year');
    }

    /** @return HasMany<RentalHomeExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(RentalHomeExpense::class)->orderBy('spent_on')->orderBy('id');
    }

    /** Yılın toplamını elle yazar; null silinir ve kayıtlara dönülür. */
    public function setTotal(int $year, ?int $minor): void
    {
        $minor === null ? $this->totals()->where('year', $year)->delete() : $this->totals()->updateOrCreate(['year' => $year], ['amount_minor' => $minor]);
    }

    /** Formdaki kaynak seçimi: "rule:12", "category:5" ya da boş. */
    public function source(): string
    {
        return match (true) {
            $this->recurring_rule_id !== null => 'rule:'.$this->recurring_rule_id,
            $this->category_id !== null => 'category:'.$this->category_id,
            default => '',
        };
    }
}
