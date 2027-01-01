<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Brüt maaş kayıtları (ADR 0100). Net saklanmaz, hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Ayın ilk günü.
            $table->date('month');
            $table->string('kind', 8);
            $table->unsignedBigInteger('gross_minor');
            $table->boolean('new_job')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'month', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_entries');
    }
};
