<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Para nerede duruyor: banka, nakit, kredi kartı, birikim. Bakiye saklanmaz;
     * açılış bakiyesi + işlemler + transferlerden hesaplanır, böylece bakiye ile
     * hareketler hiçbir zaman birbirinden ayrışmaz.
     */
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('type', 20); // cash | bank | credit_card | savings
            $table->char('currency', 3);
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'name']);
            $table->index(['user_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
