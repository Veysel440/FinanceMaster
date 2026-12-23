<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harcama planı tercihleri (ADR 0059). Yalnızca kullanıcının seçimleri saklanır;
 * limitler ve tahmin her istekte hesaplanır.
 *
 * planning_accounts: hangi hesaplar harcama planına (spending) ya da acil durum
 * fonuna (emergency) girer. Satır yoksa varsayılan hesap türleri geçerlidir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spending_plan_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('source', 8)->default('auto');
            $table->date('payday')->nullable();
            $table->foreignId('recurring_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->unsignedBigInteger('reserve_minor')->nullable();
            $table->unsignedBigInteger('savings_minor')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'currency']);
        });
        Schema::create('planning_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 12);

            $table->unique(['user_id', 'purpose', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_accounts');
        Schema::dropIfExists('spending_plan_settings');
    }
};
