<?php

namespace App\Services;

use App\Models\BudgetAlert;
use App\Notifications\BudgetLimitExceededNotification;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Outbox'taki (budget_alerts) uyarıları gönderir; teslim "en az bir kez"dir.
 *
 * 1. Sahiplenme: koşullu bir UPDATE satırı pending → sending yapar ve zamanını
 *    yazar. Yalnızca bu güncellemeyi kazanan süreç gönderir; istek sonrası
 *    gönderim ile zamanlanmış görev aynı uyarıyı iki kez göndermez.
 * 2. Gönderim başarılıysa sending → sent; hata verirse sending → pending
 *    (deneme hakkı bittiyse failed).
 * 3. Süreç 1 ile 2 arasında çökerse satır sending'de kalır. STALE_MINUTES
 *    geçince zamanlanmış görev onu yeniden sahiplenir. Bu yüzden uyarı
 *    kaybolmaz; en kötü durumda (gönderimden hemen sonra çökme) iki kez gider.
 */
class BudgetAlertRelay
{
    /** Bu kadar denemeden sonra satır failed olur (günlüğe hata yazılır). */
    public const MAX_ATTEMPTS = 5;

    /** Bu süreden eski sahiplenmeler yarıda kalmış sayılır. */
    public const STALE_MINUTES = 10;

    /**
     * @param  list<int>|null  $ids  Yalnızca bu uyarılar; null ise bekleyenlerin ve yarıda kalanların hepsi.
     * @return int Gönderilen uyarı sayısı.
     */
    public function deliver(?array $ids = null): int
    {
        $query = BudgetAlert::where(fn (Builder $q) => $this->claimable($q))
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->orderBy('id');

        if ($ids !== null) {
            if ($ids === []) {
                return 0;
            }
            $query->whereIn('id', $ids);
        } else {
            $this->failExhausted();
        }

        $sent = 0;
        foreach ($query->pluck('id') as $id) {
            $sent += $this->deliverOne($id) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Son denemesinde çöken satır sending'de kalır ve deneme hakkı bittiği için
     * bir daha sahiplenilmez; sessizce takılmasın diye failed yapılıp günlüğe yazılır.
     */
    private function failExhausted(): void
    {
        $stuck = BudgetAlert::where('status', BudgetAlert::SENDING)
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->where('claimed_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->pluck('id');
        if ($stuck->isEmpty()) {
            return;
        }

        BudgetAlert::whereIn('id', $stuck)->where('status', BudgetAlert::SENDING)
            ->update(['status' => BudgetAlert::FAILED, 'claimed_at' => null]);
        Log::error('Bütçe uyarısı son denemede yarıda kaldı, gönderilemedi.', ['budget_alert_ids' => $stuck->all()]);
    }

    /** @param  Builder<BudgetAlert>  $query */
    private function claimable(Builder $query): void
    {
        $query->where('status', BudgetAlert::PENDING)
            ->orWhere(fn (Builder $q) => $q->where('status', BudgetAlert::SENDING)
                ->where('claimed_at', '<', now()->subMinutes(self::STALE_MINUTES)));
    }

    private function deliverOne(int $id): bool
    {
        // Saniyeye yuvarlanır: veritabanındaki değerle birebir karşılaştırılabilsin.
        $claimedAt = now()->startOfSecond();
        // Koşullar sorgu anında yeniden değerlendirilir: iki süreç aynı satırı
        // seçse de yalnızca biri güncelleyebilir.
        $claimed = BudgetAlert::whereKey($id)
            ->where(fn (Builder $q) => $this->claimable($q))
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->update([
                'status' => BudgetAlert::SENDING,
                'claimed_at' => $claimedAt,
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
            // Kuyruğa atmak "gönderildi" demek değildir: e-posta burada, eşzamanlı
            // gönderilir; hata yakalanır ve uyarı yeniden denenir. Bu kod zaten
            // kuyruktaki DeliverBudgetAlerts işinde ya da zamanlayıcıda çalışır.
            $alert->budget->user->notifyNow(new BudgetLimitExceededNotification($alert));
        } catch (Throwable $e) {
            $failed = $alert->attempts >= self::MAX_ATTEMPTS;
            $this->settle($id, $claimedAt, $failed ? BudgetAlert::FAILED : BudgetAlert::PENDING);
            $context = ['budget_alert_id' => $id, 'attempts' => $alert->attempts, 'error' => $e->getMessage()];
            $failed
                ? Log::error('Bütçe uyarısı deneme hakkı bitti, gönderilemedi.', $context)
                : Log::warning('Bütçe uyarısı gönderilemedi, yeniden denenecek.', $context);

            return false;
        }

        $this->settle($id, $claimedAt, BudgetAlert::SENT, ['delivered_at' => now()]);

        return true;
    }

    /** @param  array<string, mixed>  $extra */
    private function settle(int $id, CarbonInterface $claimedAt, string $status, array $extra = []): void
    {
        // Yalnızca hâlâ bu sürecin sahiplendiği satır güncellenir; çok yavaş bir
        // gönderimin satırı bu arada başka süreç yeniden sahiplendiyse dokunulmaz.
        BudgetAlert::whereKey($id)->where('status', BudgetAlert::SENDING)->where('claimed_at', $claimedAt)
            ->update(['status' => $status, 'claimed_at' => null, ...$extra]);
    }
}
