<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kullanıcının öğrenilmiş ekstre şablonları (ADR 0020): bir dosyanın
 * başlık parmak izi → sütun eşlemesi. Dosyanın kendisi değil, yalnızca
 * sütun adları ve eşleme saklanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            /** Sadeleştirilmiş, sıralanmış başlık adlarının SHA-256'sı. */
            $table->char('fingerprint', 64);
            /** Başlık satırı, dosyadaki sırasıyla (her ad en fazla 100 karakter). */
            $table->json('headers');
            /** Alan → {name, index}; ad önce, sıra yedek olarak kullanılır. */
            $table->json('mapping');
            $table->boolean('invert')->default(false);
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_templates');
    }
};
