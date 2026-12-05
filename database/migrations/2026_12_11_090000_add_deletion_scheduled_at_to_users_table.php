<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hesap silme bekleme süresi: kullanıcı silme isteyince hesap hemen silinmez,
 * bu tarihte silinir. O zamana kadar giriş yapıp isteği iptal edebilir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deletion_scheduled_at')->nullable()->after('is_demo')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deletion_scheduled_at']);
            $table->dropColumn('deletion_scheduled_at');
        });
    }
};
