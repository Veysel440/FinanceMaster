<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tekrarlayan gelir/gider kuralı (kira, maaş, abonelik). Tarihler her
     * seferinde başlangıç tarihinden hesaplanır: 31 Ocak'ta başlayan aylık
     * kural Şubat'ta 28'ine, Mart'ta yeniden 31'ine düşer, kayma birikmez.
     */
    public function up(): void
    {
        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['income', 'expense']);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('description', 255)->nullable();
            $table->enum('frequency', ['weekly', 'monthly', 'yearly']);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            /** Üretilmiş tekrar sayısı; sıradaki tarih start_date + count × aralık. */
            $table->unsignedInteger('occurrence_count')->default(0);
            /** Sıradaki tekrarın tarihi; kural bittiyse null. */
            $table->date('next_run_on')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamps();

            $table->index(['next_run_on', 'paused_at']);
            $table->index('user_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('recurring_rule_id')->nullable()->after('category_id')
                ->constrained('recurring_rules')->nullOnDelete();
            /** Kuralın hangi tekrarı; aynı tekrar ikinci kez yazılamaz. */
            $table->date('recurring_occurrence_on')->nullable()->after('recurring_rule_id');

            $table->unique(['recurring_rule_id', 'recurring_occurrence_on']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['recurring_rule_id', 'recurring_occurrence_on']);
            $table->dropConstrainedForeignId('recurring_rule_id');
            $table->dropColumn('recurring_occurrence_on');
        });

        Schema::dropIfExists('recurring_rules');
    }
};
