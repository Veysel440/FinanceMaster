<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşlem bölme (ADR 0038). Yalnızca ana kategoriden başka kategoriye ayrılan
 * paylar durur; ana kategorinin payı "tutar − ayrılanlar" olduğu için saklanmaz.
 * Tabloyu kaldırmak işlemleri bozmaz: tutarlar ana kategoriye döner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_minor');

            $table->unique(['transaction_id', 'category_id']);
            // Kategori toplamları yalnızca bu dizinden okunur.
            $table->index(['user_id', 'transaction_id', 'category_id', 'amount_minor'], 'transaction_splits_user_cover_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_splits');
    }
};
