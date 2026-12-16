<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finansal senaryolar (ADR 0035): "ya olursa" değişikliklerinin listesi.
 * Hesaplanan sonuç saklanmaz; her açılışta güncel veriden çıkarılır.
 * Kural silinirse değişiklik kalır ama etkisizleşir (SET NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->char('currency', 3);
            $table->timestamps();
        });

        Schema::create('scenario_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('label', 120)->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->smallInteger('percent')->nullable();
            $table->date('starts_on');
            $table->unsignedSmallInteger('months')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scenario_changes');
        Schema::dropIfExists('scenarios');
    }
};
