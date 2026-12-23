<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gider sınıfları (ADR 0058). Hazır kategoriler herkes için ortak olduğundan
 * kullanıcının seçimi kategori tablosuna değil ayrı tabloya yazılır. İşlemdeki
 * sütun yalnızca o işlem için kategorinin sınıfını ezer.
 *
 * Gelir-gider dizini sınıfı ve krediyi de kapsar: aylık özet tabloya gitmeden
 * dizinden okunur. Eskisiyle aynı sütun sırasıyla başlar ve onun yerine geçer.
 */
return new class extends Migration
{
    private const INDEX = 'transactions_user_class_cover_index';

    private const OLD_INDEX = 'transactions_user_ledger_cover_index';

    public function up(): void
    {
        Schema::create('category_expense_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('expense_class', 24);
            $table->timestamps();

            $table->unique(['user_id', 'category_id']);
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('expense_class', 24)->nullable()->after('category_id');
        });
        Schema::table('transactions', fn (Blueprint $table) => $table->index(['user_id', 'currency', 'date', 'type', 'category_id', 'expense_class', 'loan_id', 'amount_minor'], self::INDEX));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(self::OLD_INDEX));
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->index(['user_id', 'currency', 'date', 'type', 'category_id', 'amount_minor'], self::OLD_INDEX));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('expense_class'));
        Schema::dropIfExists('category_expense_classes');
    }
};
