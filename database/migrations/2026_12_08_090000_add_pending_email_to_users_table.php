<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-posta değişikliği doğrulanana kadar yeni adres beklemede tutulur.
 * Bağlantıdaki belirteç düz saklanmaz; yalnızca SHA-256 özeti tutulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email')->nullable()->after('email');
            $table->char('email_change_token', 64)->nullable()->unique()->after('pending_email');
            $table->timestamp('email_change_expires_at')->nullable()->after('email_change_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email_change_token']);
            $table->dropColumn(['pending_email', 'email_change_token', 'email_change_expires_at']);
        });
    }
};
