<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demo modunda her ziyaretçiye açılan geçici hesap. Bu hesaplar dışarıya
     * e-posta göndermez, adres/parola değiştiremez ve süresi dolunca silinir.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('locale');
            $table->index(['is_demo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_demo', 'created_at']);
            $table->dropColumn('is_demo');
        });
    }
};
