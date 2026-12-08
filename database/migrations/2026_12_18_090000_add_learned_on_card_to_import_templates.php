<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Şablonun öğrenildiği hesap türü (ADR 0020): kartta öğrenilen "harcama
 * artı yazılır" yönü aynı başlıklı banka dosyasını ters çevirmesin. Eski
 * şablonlarda bilinmez (null) ve yönleri olduğu gibi uygulanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_templates', function (Blueprint $table) {
            $table->boolean('learned_on_card')->nullable()->after('invert');
        });
    }

    public function down(): void
    {
        Schema::table('import_templates', function (Blueprint $table) {
            $table->dropColumn('learned_on_card');
        });
    }
};
