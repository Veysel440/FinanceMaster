<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hedef arşivleme ve otomatik birikim geri alma (ADR 0032).
 *
 * - goals.archived_at: katkı geçmişi olan hedef silinmez, arşivlenir.
 * - goal_autosave_runs.reversed_at: geri alınan çalışma; kayıt kalır, aynı ay
 *   yeniden işlenmez ((hedef, ay) benzersizliği).
 * - Çalışmanın transferi ve katkısı artık bağımsız silinemez: yabancı anahtar
 *   SET NULL yerine RESTRICT. Uygulama 409 döner; doğrudan model ya da SQL
 *   silmesi de veritabanında reddedilir. Bağ yalnızca geri alma ile çözülür.
 *
 * Veri değiştirilmez; mevcut satırlar yeni kısıtla uyumludur (bağlı transfer
 * ve katkı zaten var ya da bağ boştur).
 *
 * Geri alma kayıplıdır: arşiv ve geri alma işaretleri silinir. Geri alınmış bir
 * çalışma, işareti gidince "transfersiz, katkısız saved" görünür; bu yüzden
 * canlıda geri alma yerine yedekten dönülmelidir (ADR 0016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('end_date');
        });

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->timestamp('reversed_at')->nullable()->after('ran_on');
            $table->dropForeign(['goal_contribution_id']);
            $table->dropForeign(['transfer_id']);
        });

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreign('goal_contribution_id')->references('id')->on('goal_contributions')->restrictOnDelete();
            $table->foreign('transfer_id')->references('id')->on('transfers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->dropForeign(['goal_contribution_id']);
            $table->dropForeign(['transfer_id']);
        });

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreign('goal_contribution_id')->references('id')->on('goal_contributions')->nullOnDelete();
            $table->foreign('transfer_id')->references('id')->on('transfers')->nullOnDelete();
            $table->dropColumn('reversed_at');
        });

        Schema::table('goals', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
