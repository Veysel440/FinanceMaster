<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Finansal kayıtların değişiklik geçmişi. Yalnızca eklenir; güncelleme ve
     * silme model düzeyinde engellenir. Kayıt, değişikliği yapan yazma ile aynı
     * veritabanı işleminde yazılır: biri olup diğeri olmayamaz.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('action', 40);           // transaction.created, transfer.deleted, ...
            $table->string('subject_type', 20);     // transaction | transfer | account | budget | goal
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'id']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
