<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tutarı her dönem değişen kural (fatura) işlem yazmaz; günü gelen tekrar burada
 * bekler ve gerçek tutarla kapanır (ADR 0054). Kapanan satır silinir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->boolean('amount_varies')->default(false)->after('currency');
        });

        Schema::create('recurring_pendings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_rule_id')->constrained()->cascadeOnDelete();
            $table->date('due_on');
            $table->timestamp('created_at')->nullable();
            $table->unique(['recurring_rule_id', 'due_on']);
            $table->index(['user_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_pendings');
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->dropColumn('amount_varies');
        });
    }
};
