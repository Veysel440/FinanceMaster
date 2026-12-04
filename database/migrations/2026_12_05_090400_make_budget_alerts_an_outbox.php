<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * budget_alerts bir outbox olur: uyarı, gideri kaydeden veritabanı işlemiyle
     * birlikte "pending" yazılır; bildirim commit'ten sonra gönderilir ve satır
     * "sent" olur. Gönderim başarısız olursa zamanlanmış görev yeniden dener.
     * Tutarlar uyarının oluştuğu andaki hâliyle saklanır.
     */
    public function up(): void
    {
        Schema::table('budget_alerts', function (Blueprint $table) {
            $table->string('status', 10)->default('pending')->after('threshold'); // pending | sent | skipped
            $table->bigInteger('spent_minor')->default(0)->after('status');
            $table->bigInteger('limit_minor')->default(0)->after('spent_minor');
            $table->char('currency', 3)->nullable()->after('limit_minor');
            $table->unsignedSmallInteger('attempts')->default(0)->after('currency');
            $table->timestamp('delivered_at')->nullable()->after('attempts');

            $table->index(['status', 'created_at']);
        });

        // Bu tablodan önceki uyarılar zaten gönderilmişti.
        DB::table('budget_alerts')->update(['status' => 'sent', 'delivered_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('budget_alerts', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['status', 'spent_minor', 'limit_minor', 'currency', 'attempts', 'delivered_at']);
        });
    }
};
