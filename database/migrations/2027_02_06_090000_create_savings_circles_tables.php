<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gün takibi (ADR 0093). Miktarlar birimin on binde biridir; alacak ve borç saklanmaz, dönemlerden hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_circles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('asset', 12);
            $table->unsignedBigInteger('quantity');
            $table->unsignedTinyInteger('shares')->default(1);
            $table->string('frequency', 12);
            $table->date('starts_on');
            $table->timestamps();
        });

        Schema::create('savings_circle_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('savings_circle_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->date('due_on');
            $table->boolean('mine')->default(false);
            $table->string('person', 60)->nullable();
            // İkisi birlikte dolar: işaretlenen dönemin günü ve o gün verilen ya da alınan miktar.
            $table->date('done_on')->nullable();
            $table->unsignedBigInteger('quantity')->nullable();
            $table->timestamps();
            $table->unique(['savings_circle_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_circle_rounds');
        Schema::dropIfExists('savings_circles');
    }
};
