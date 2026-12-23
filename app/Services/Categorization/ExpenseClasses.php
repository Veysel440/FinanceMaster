<?php

namespace App\Services\Categorization;

use App\Domain\Expense\ExpenseClass;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kullanıcının kategori → gider sınıfı seçimleri (ADR 0058). Öneri yalnızca
 * gösterilir; kullanıcı kaydetmeden hiçbir hesaba girmez.
 */
final class ExpenseClasses
{
    /** @var list<array{ExpenseClass, list<string>}> */
    private const RULES = [
        [ExpenseClass::MandatoryFixed, ['kira', 'rent', 'aidat', 'dues', 'kredi', 'loan', 'faiz', 'interest', 'mortgage', 'sigorta', 'insurance', 'kasko', 'vergi', 'tax', 'okul', 'school', 'kres', 'nafaka']],
        [ExpenseClass::OptionalFixed, ['abonelik', 'subscription', 'uyelik', 'membership', 'spor salonu', 'gym', 'dijital', 'streaming']],
        [ExpenseClass::MandatoryVariable, ['market', 'grocer', 'gida', 'food', 'manav', 'kasap', 'firin', 'bakkal', 'fatura', 'bill', 'utilit', 'elektrik', 'electric', 'dogalgaz', 'gas', 'su', 'water', 'internet', 'telefon', 'phone', 'ulasim', 'transport', 'benzin', 'yakit', 'fuel', 'saglik', 'health', 'eczane', 'pharmacy', 'ilac', 'doktor', 'hastane', 'egitim', 'education', 'cocuk', 'bebek', 'child']],
        [ExpenseClass::OptionalVariable, ['eglence', 'entertain', 'kafe', 'cafe', 'coffee', 'kahve', 'restoran', 'restaurant', 'lokanta', 'yemek', 'dining', 'giyim', 'clothes', 'clothing', 'kozmetik', 'hobi', 'hobby', 'tatil', 'holiday', 'travel', 'gezi', 'seyahat', 'hediye', 'gift', 'oyun', 'game', 'sinema', 'kitap', 'book', 'elektronik', 'spor', 'sport', 'evcil']],
    ];

    public static function suggest(string $categoryName): ?ExpenseClass
    {
        return NameRules::match($categoryName, self::RULES);
    }

    /** @return array<int, string> kategori kimliği => sınıf */
    public function chosen(int $userId): array
    {
        return DB::table('category_expense_classes')->where('user_id', $userId)->pluck('expense_class', 'category_id')->all();
    }

    /**
     * Seçimleri yazar; null seçimi siler. Kullanıcının göremediği kategori varsa hiçbiri yazılmaz.
     *
     * @param  array<int, string|null>  $classes  kategori kimliği => sınıf
     */
    public function save(int $userId, array $classes): void
    {
        $visible = Category::whereKey(array_keys($classes))->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))->count();
        if ($visible !== count($classes)) {
            throw ValidationException::withMessages(['classes' => __('expenses.badCategory')]);
        }

        DB::transaction(function () use ($userId, $classes) {
            $chosen = array_filter($classes, fn (?string $class) => $class !== null);
            DB::table('category_expense_classes')->where('user_id', $userId)->whereIn('category_id', array_keys(array_diff_key($classes, $chosen)))->delete();
            DB::table('category_expense_classes')->upsert(
                array_map(fn (int $id, string $class) => ['user_id' => $userId, 'category_id' => $id, 'expense_class' => $class, 'created_at' => now(), 'updated_at' => now()], array_keys($chosen), $chosen),
                ['user_id', 'category_id'],
                ['expense_class', 'updated_at'],
            );
        });
    }
}
