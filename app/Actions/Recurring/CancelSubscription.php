<?php

namespace App\Actions\Recurring;

use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcı aboneliği sağlayıcıda iptal ettiğini bildirir: kural durur, iptal
 * günü yazılır. Uygulama sağlayıcıyla hiçbir işlem yapmaz (ADR 0063).
 */
final class CancelSubscription
{
    public function __construct(private SaveRecurringRule $save) {}

    public function handle(RecurringRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            // Yinelenen istek ilk iptal gününü değiştirmez.
            if (SubscriptionDetail::where('recurring_rule_id', $rule->id)->whereNotNull('cancelled_on')->lockForUpdate()->exists()) {
                return;
            }
            $this->save->update($rule, ['paused' => true]);
            SubscriptionDetail::updateOrCreate(['recurring_rule_id' => $rule->id], ['user_id' => $rule->user_id, 'cancelled_on' => BusinessDate::todayString(), 'restarted_on' => null]);
        });
    }
}
