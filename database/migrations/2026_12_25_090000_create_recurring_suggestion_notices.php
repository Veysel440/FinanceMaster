<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Düzenli ödemeden kural önerisi (ADR 0027): kullanıcı ayarı ve seri başına
 * bir kayıt. Kayıt hem "bildirildi" hem "gizlendi" bilgisini taşır; bir seri
 * en çok bir kez bildirilir, gizlenen seri bir daha önerilmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('recurring_suggestions')->default(true)->after('spending_alerts');
        });

        Schema::create('recurring_suggestion_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // RecurringDetector'ün seri anahtarı: sha1(hesap|tür|açıklama) ilk 16 hanesi.
            $table->char('series_key', 16);
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->unique(['user_id', 'series_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_suggestion_notices');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('recurring_suggestions');
        });
    }
};
