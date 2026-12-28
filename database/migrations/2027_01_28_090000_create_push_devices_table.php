<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anlık bildirim isteyen telefonlar (ADR 0083). Satır, telefonun oturum
 * belirtecine bağlıdır: çıkış, şifre değişikliği ya da hesap silme belirteci
 * sildiğinde satır da gider ve o telefona bir daha bildirim gitmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 255)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('platform', 7);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
    }
};
