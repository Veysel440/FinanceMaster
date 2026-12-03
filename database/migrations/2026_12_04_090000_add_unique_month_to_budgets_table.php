<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aynı kullanıcı, kategori ve ay için tek bütçe olabilir.
     * Mevcut tekrar eden kayıtlar varsa migration durur; önce elle temizlenmelidir.
     */
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->unique(['user_id', 'category_id', 'month'], 'budgets_user_category_month_unique');
        });
    }

    public function down(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->dropUnique('budgets_user_category_month_unique');
        });
    }
};
