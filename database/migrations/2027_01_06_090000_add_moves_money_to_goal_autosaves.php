<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planın para taşıyıp taşımadığı açıkça saklanır (ADR 0045). Önceden hesap
 * kimliklerinden çıkarılıyordu; iki hesap da silinince (nullOnDelete) transfer
 * planı sessizce yalnız katkı yazan plana dönüşüyordu.
 *
 * Hesabı kalmamış eski plan tahminle düzeltilmez: denetim kaydındaki son hesap
 * bilgisi, o da yoksa transfer yazmış bir çalışma kanıt sayılır. Kanıtı olan
 * plan transfer planı olarak işaretlenir; çalıştırıcı ilk vadede hesap
 * bulamayınca katkı yazmaz, planı durdurur ve kullanıcıya bildirir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goal_autosaves', function (Blueprint $table) {
            $table->boolean('moves_money')->default(false)->after('day');
        });

        DB::table('goal_autosaves')
            ->where(fn ($q) => $q->whereNotNull('from_account_id')->orWhereNotNull('to_account_id'))
            ->update(['moves_money' => true]);

        DB::table('goal_autosaves')->where('moves_money', false)->orderBy('id')->select('id', 'user_id')
            ->chunkById(500, function ($plans) {
                foreach ($plans as $plan) {
                    if ($this->movedMoney((int) $plan->id, (int) $plan->user_id)) {
                        DB::table('goal_autosaves')->where('id', $plan->id)->update(['moves_money' => true]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('goal_autosaves', function (Blueprint $table) {
            $table->dropColumn('moves_money');
        });
    }

    private function movedMoney(int $planId, int $userId): bool
    {
        $accounts = null;
        $rows = DB::table('audit_logs')
            ->where('user_id', $userId)->where('subject_type', 'goal_autosave')->where('subject_id', $planId)
            ->orderBy('id')->pluck('after');
        foreach ($rows as $after) {
            $after = json_decode((string) $after, true);
            foreach (['from_account_id', 'to_account_id'] as $key) {
                if (is_array($after) && array_key_exists($key, $after)) {
                    $accounts[$key] = $after[$key];
                }
            }
        }

        return $accounts !== null
            ? array_filter($accounts) !== []
            : DB::table('goal_autosave_runs')->where('goal_autosave_id', $planId)->whereNotNull('transfer_id')->exists();
    }
};
