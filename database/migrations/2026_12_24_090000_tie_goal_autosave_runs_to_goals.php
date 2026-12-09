<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Otomatik birikim çalışma kayıtları hedefe bağlanır (ADR 0025). "Bir ay bir
 * kez" planın değil hedefin kuralıdır: plan silinip yeniden kurulsa da aynı ay
 * ikinci kez ayrılmaz. Plan silinince geçmiş kalır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreignId('goal_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::table('goal_autosave_runs')->update([
            'goal_id' => DB::raw('(SELECT goal_id FROM goal_autosaves WHERE goal_autosaves.id = goal_autosave_runs.goal_autosave_id)'),
        ]);

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreignId('goal_id')->nullable(false)->change();
            // Eski (plan, ay) dizini yabancı anahtarın da dizinidir: önce anahtar kalkar.
            $table->dropForeign(['goal_autosave_id']);
            $table->dropUnique(['goal_autosave_id', 'period']);
            $table->unique(['goal_id', 'period']);
        });

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreignId('goal_autosave_id')->nullable()->change();
            $table->foreign('goal_autosave_id')->references('id')->on('goal_autosaves')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Planı silinmiş (sahipsiz) kayıtlar eski şemaya sığmaz.
        DB::table('goal_autosave_runs')->whereNull('goal_autosave_id')->delete();

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->dropForeign(['goal_autosave_id']);
        });

        Schema::table('goal_autosave_runs', function (Blueprint $table) {
            $table->foreignId('goal_autosave_id')->nullable(false)->change();
            $table->foreign('goal_autosave_id')->references('id')->on('goal_autosaves')->cascadeOnDelete();
            $table->unique(['goal_autosave_id', 'period']);
            $table->dropForeign(['goal_id']);
            $table->dropUnique(['goal_id', 'period']);
            $table->dropColumn('goal_id');
        });
    }
};
