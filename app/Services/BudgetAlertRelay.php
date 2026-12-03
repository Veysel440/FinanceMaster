<?php

namespace App\Services;

use App\Models\BudgetAlert;
use App\Notifications\BudgetLimitExceededNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Outbox'taki (budget_alerts, status = pending) uyarıları gönderir.
 *
 * Her satır önce koşullu bir UPDATE ile sahiplenilir (pending → sent); yalnızca
 * bu güncellemeyi kazanan süreç bildirimi gönderir. Böylece istek sonrası
 * gönderim ile zamanlanmış yeniden deneme aynı uyarıyı iki kez göndermez.
 * Gönderim hata verirse satır pending'e döner ve sonraki çalışmada denenir.
 */
class BudgetAlertRelay
{
    /** Bu kadar denemeden sonra satır bırakılır (günlüğe yazılır). */
    public const MAX_ATTEMPTS = 5;

    /**
     * @param  list<int>|null  $ids  Yalnızca bu uyarılar; null ise bekleyenlerin hepsi.
     * @return int Gönderilen uyarı sayısı.
     */
    public function deliver(?array $ids = null): int
    {
        $query = BudgetAlert::where('status', BudgetAlert::PENDING)
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->orderBy('id');

        if ($ids !== null) {
            if ($ids === []) {
                return 0;
            }
            $query->whereIn('id', $ids);
        }

        $sent = 0;
        foreach ($query->pluck('id') as $id) {
            $sent += $this->deliverOne($id) ? 1 : 0;
        }

        return $sent;
    }

    private function deliverOne(int $id): bool
    {
        $claimed = BudgetAlert::whereKey($id)
            ->where('status', BudgetAlert::PENDING)
            ->update([
                'status' => BudgetAlert::SENT,
                'delivered_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
            ]);

        if ($claimed === 0) {
            return false; // Başka bir süreç aldı.
        }

        $alert = BudgetAlert::with('budget.category', 'budget.user')->find($id);

        if (! $alert?->budget) {
            return false; // Bütçe silinmiş; gönderilecek bir şey yok.
        }

        try {
            $alert->budget->user->notify(new BudgetLimitExceededNotification($alert));
        } catch (Throwable $e) {
            BudgetAlert::whereKey($id)->update(['status' => BudgetAlert::PENDING, 'delivered_at' => null]);
            Log::warning('Bütçe uyarısı gönderilemedi, yeniden denenecek.', ['budget_alert_id' => $id, 'error' => $e->getMessage()]);

            return false;
        }

        return true;
    }
}
