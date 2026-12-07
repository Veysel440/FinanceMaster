<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Otomatik kategori kuralları (ADR 0019): açıklama, tür, hesap ve tutar
 * koşullarına uyan kayda kategori (ve isteğe bağlı temiz açıklama) verir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            /** Küçük sayı önce denenir; eşitlikte önce eklenen. */
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);

            $table->enum('match_type', ['contains', 'starts_with', 'equals']);
            $table->string('pattern', 100);
            $table->enum('type', ['income', 'expense'])->nullable();
            // Hesap silinirse kural daha geniş kapsamla sürmesin, onunla gider.
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_min_minor')->nullable();
            $table->bigInteger('amount_max_minor')->nullable();
            $table->char('currency', 3)->nullable();

            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('rename_to', 200)->nullable();

            $table->timestamp('last_applied_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_rules');
    }
};
