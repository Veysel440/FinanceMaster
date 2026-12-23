<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Uygulamanın kullandığı kategoriye (kredi faizi) dilden bağımsız sabit anahtar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('system_key', 32)->nullable()->after('is_default');
            // Anahtar önde: dizin, user_id yabancı anahtarının yerine geçmez ve geri alınabilir.
            $table->unique(['system_key', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['system_key', 'user_id']);
            $table->dropColumn('system_key');
        });
    }
};
