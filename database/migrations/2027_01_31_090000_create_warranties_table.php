<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Garanti ve iade takibi (ADR 0086). Son günler saklanmaz, teslim gününden hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // İşlem silinirse garanti kaydı kalır.
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('seller', 80)->nullable();
            $table->boolean('online');
            $table->date('delivered_on');
            $table->unsignedSmallInteger('return_days')->nullable();
            $table->unsignedSmallInteger('warranty_months');
            $table->unsignedSmallInteger('repair_days')->default(0);
            $table->date('closed_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranties');
    }
};
