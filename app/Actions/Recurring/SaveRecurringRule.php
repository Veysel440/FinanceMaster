<?php

namespace App\Actions\Recurring;

use App\Models\Account;
use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kural oluşturur ya da günceller. Oluşturulunca başlangıcı bugün ya da
 * geçmişte olan tekrarlar hemen yazılır (bugün başlayan kira bugün görünür).
 */
class SaveRecurringRule
{
    public function __construct(
        private AuditLogger $audit,
        private GenerateRecurringTransactions $generate,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(int $userId, array $data): RecurringRule
    {
        $rule = DB::transaction(function () use ($userId, $data) {
            // Takvim, tahmin ve zamanlayıcı her istekte kuralları gezer: sayı sınırlıdır.
            // Kullanıcı satırı kilitlenir; eşzamanlı iki istek sınırı birlikte aşamaz.
            User::whereKey($userId)->lockForUpdate()->first();
            if (RecurringRule::where('user_id', $userId)->count() >= RecurringRule::MAX_PER_USER) {
                throw ValidationException::withMessages(['frequency' => __('errors.recurring.limit', ['max' => RecurringRule::MAX_PER_USER])]);
            }
            $rule = RecurringRule::create([...$data, 'user_id' => $userId]);
            $this->audit->created('recurring_rule', $rule);

            return $rule;
        }, attempts: 3); // Ekstre içe aktarma hesabı önce kilitler: kilitlenme yeniden denenir.

        $this->generate->handle($rule);

        return $rule->refresh();
    }

    /**
     * Takvim alanları değişmez (bkz. RecurringRule). `paused` ile durdurulup
     * sürdürülebilir; durdurulan süre içindeki tekrarlar sonradan yazılmaz.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(RecurringRule $rule, array $data): RecurringRule
    {
        DB::transaction(function () use ($rule, $data) {
            $rule = RecurringRule::whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($rule);

            $paused = $data['paused'] ?? null;
            unset($data['paused']);

            // Tutar hesabın para biriminde saklanır: 12.500 TRY'lik kira dolar
            // hesabına taşınınca 12.500 USD olmasın, yeni tutar istenir.
            if (isset($data['account_id']) && ! array_key_exists('amount', $data)) {
                $currency = Account::whereKey($data['account_id'])->value('currency');
                if ($currency !== $rule->currency) {
                    throw ValidationException::withMessages(['amount' => __('errors.recurring.currency')]);
                }
            }
            $rule->fill($data);

            if ($paused === true && ! $rule->isPaused()) {
                $rule->paused_at = now();
            } elseif ($paused === false && $rule->isPaused()) {
                $rule->paused_at = null;
                $this->skipMissed($rule);
                // İptal edilmiş abonelik yeniden başladı (ADR 0063).
                SubscriptionDetail::where('recurring_rule_id', $rule->id)->whereNotNull('cancelled_on')->update(['cancelled_on' => null, 'restarted_on' => BusinessDate::todayString()]);
            }

            // Zam uyarısı kuralın son düzenlenme anına bakar (ADR 0055); yalnız iptal günü ya da proje değişince uyarı kaybolmasın.
            $rule->timestamps = array_diff(array_keys($rule->getDirty()), ['cancel_by', 'project_id']) !== [];
            $rule->save();
            $this->audit->updated('recurring_rule', $rule, $before);
        }, attempts: 3);

        $this->generate->handle($rule);

        return $rule->refresh();
    }

    public function delete(RecurringRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            $before = $this->audit->snapshot($rule);
            // Üretilmiş işlemler kalır; kural bağı null'a düşer.
            $rule->delete();
            $this->audit->deleted('recurring_rule', $rule, $before);
        });
    }

    /** Durdurulmuşken geçen tekrarları atlar: sıradaki tekrar bugün ya da sonrası olur. */
    private function skipMissed(RecurringRule $rule): void
    {
        $today = BusinessDate::today();
        $n = $rule->occurrence_count;

        while (($date = $rule->occurrence($n)) !== null && $date->lessThan($today)) {
            $n++;
        }

        $rule->occurrence_count = $n;
    }
}
