<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devreden bütçeler (ADR 0041). Yalnızca kategorinin devir kuralı durur; devreden
 * tutar her seferinde bütçelerden ve harcamalardan hesaplanır. Tabloyu kaldırmak
 * bütçeleri bozmaz: sınırlar devirsiz hâline döner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_rollovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('mode', 7);
            $table->bigInteger('cap_minor')->nullable();
            $table->date('starts_month');
            $table->timestamps();

            $table->unique(['user_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_rollovers');
    }
};
