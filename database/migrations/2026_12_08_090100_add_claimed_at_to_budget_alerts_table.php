<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Outbox teslimi "en az bir kez" olur: satır gönderilmeden önce "sending"
     * olarak sahiplenilir ve sahiplenme zamanı yazılır. Süreç gönderimden önce
     * çökerse satır "sent" görünüp kaybolmaz; süresi geçen sahiplenme geri alınır.
     */
    public function up(): void
    {
        Schema::table('budget_alerts', function (Blueprint $table) {
            $table->timestamp('claimed_at')->nullable()->after('attempts'); // status: pending | sending | sent | skipped | failed
        });
    }

    public function down(): void
    {
        Schema::table('budget_alerts', function (Blueprint $table) {
            $table->dropColumn('claimed_at');
        });
    }
};
