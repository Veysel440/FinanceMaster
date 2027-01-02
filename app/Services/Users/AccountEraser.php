<?php

namespace App\Services\Users;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetPeriodStart;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\IdempotencyKey;
use App\Models\ImportTemplate;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Models\PortfolioTrade;
use App\Models\Project;
use App\Models\Reconciliation;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\TransactionSplit;
use App\Models\Transfer;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Bir kullanıcıya ait her satırı siler. Hesap silme (gerçek kullanıcı) ve
 * demo temizliği aynı yolu kullanır; böylece yeni bir tablo eklendiğinde
 * tek yerin güncellenmesi yeter (AccountEraserTest bütün tabloları sayar).
 *
 * Sıra yabancı anahtarlara göredir: başvuran satırlar, başvurulanlardan önce
 * silinir. Tablolar birbirine de (restrictOnDelete) bağlı olduğundan
 * kullanıcıdan başlayan basamaklı silmeye bırakılmaz. Ortak (varsayılan)
 * kategorilere ve başka kullanıcılara dokunulmaz.
 */
class AccountEraser
{
    /** Kullanıcının bütün verisini siler; kullanıcı satırı kalır. */
    public function purgeData(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->notifications()->delete();
            $user->tokens()->delete();
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            IdempotencyKey::where('user_id', $user->id)->delete();
            // Öğrenilen ekstre şablonları ve SMS kalıpları başlık, kart sonu
            // gibi kişisel veri taşır; yabancı anahtarın basamaklı silmesine
            // güvenilmez (demo temizliği kullanıcı satırını bırakır).
            ImportTemplate::where('user_id', $user->id)->delete();
            SmsPattern::where('user_id', $user->id)->delete();
            SmsReceipt::where('user_id', $user->id)->delete();
            DB::table('monthly_summary_deliveries')->where('user_id', $user->id)->delete();
            DB::table('payment_reminders')->where('user_id', $user->id)->delete();
            DB::table('spending_alerts')->where('user_id', $user->id)->delete();
            DB::table('recurring_pendings')->where('user_id', $user->id)->delete();
            DB::table('recurring_suggestion_notices')->where('user_id', $user->id)->delete();
            DB::table('inflation_notices')->where('user_id', $user->id)->delete();
            DB::table('category_expense_classes')->where('user_id', $user->id)->delete();
            DB::table('card_payoff_plans')->where('user_id', $user->id)->delete();
            DB::table('spending_plan_settings')->where('user_id', $user->id)->delete();
            // Dönemler birlikte gider; portföy kaydına ve transfere RESTRICT ile bağlıdır (ADR 0094), onlardan önce silinir.
            DB::table('savings_circles')->where('user_id', $user->id)->delete();
            // Vadeli hesap da transfere RESTRICT ile bağlıdır (ADR 0096).
            DB::table('zakat_settings')->where('user_id', $user->id)->delete();
            DB::table('zakat_years')->where('user_id', $user->id)->delete();
            DB::table('zakat_payments')->where('user_id', $user->id)->delete();
            DB::table('term_deposits')->where('user_id', $user->id)->delete();
            DB::table('vehicles')->where('user_id', $user->id)->delete();
            DB::table('warranties')->where('user_id', $user->id)->delete();
            DB::table('stock_watches')->where('user_id', $user->id)->delete();
            DB::table('stock_days')->where('user_id', $user->id)->delete();
            DB::table('salary_links')->where('user_id', $user->id)->delete();
            DB::table('salary_entries')->where('user_id', $user->id)->delete();
            DB::table('rental_home_expenses')->where('user_id', $user->id)->delete();
            DB::table('rental_homes')->where('user_id', $user->id)->delete();
            DB::table('rent_tax_answers')->where('user_id', $user->id)->delete();
            DB::table('rents')->where('user_id', $user->id)->delete();
            DB::table('subscription_details')->where('user_id', $user->id)->delete();
            DB::table('financial_insights')->where('user_id', $user->id)->delete();
            DB::table('financial_health_snapshots')->where('user_id', $user->id)->delete();
            DB::table('emergency_fund_settings')->where('user_id', $user->id)->delete();
            DB::table('planning_accounts')->where('user_id', $user->id)->delete();
            DB::table('category_cpi_groups')->where('user_id', $user->id)->delete();
            BudgetAlert::query()->whereIn('budget_id', Budget::where('user_id', $user->id)->select('id'))->delete();
            Budget::where('user_id', $user->id)->delete();
            BudgetPeriodStart::where('user_id', $user->id)->delete();
            BudgetRollover::where('user_id', $user->id)->delete();
            // Otomatik birikim çalışmaları transfere ve katkıya RESTRICT ile bağlıdır (ADR 0032): önce onlar.
            GoalAutosaveRun::query()->whereIn('goal_id', Goal::where('user_id', $user->id)->select('id'))->delete();
            // Altın ve döviz kayıtları da transfere RESTRICT ile bağlıdır (ADR 0040).
            PortfolioTrade::where('user_id', $user->id)->delete();
            // Borçlar ve krediler; ödemeleri birlikte gider, transfer, işlem ve hesaba RESTRICT ile bağlıdır (ADR 0043).
            PersonalDebt::where('user_id', $user->id)->delete();
            Loan::where('user_id', $user->id)->delete();
            Transfer::where('user_id', $user->id)->delete();
            // Senaryo değişiklikleri senaryoyla birlikte gider (ADR 0035).
            Scenario::where('user_id', $user->id)->delete();
            // Elle izlenen varlık ve borçlar; değerleri birlikte gider (ADR 0036).
            NetWorthItem::where('user_id', $user->id)->delete();
            // Mutabakatlar; beklemede bırakılan hareket kayıtları birlikte gider (ADR 0037).
            Reconciliation::where('user_id', $user->id)->delete();
            // İşlemler kurala nullOnDelete ile bağlıdır; ikisi de aşağıda silinir.
            RecurringRule::where('user_id', $user->id)->delete();
            // Bölme payları kategoriye (restrict) bağlıdır; işlemle birlikte gider (ADR 0038).
            TransactionSplit::where('user_id', $user->id)->delete();
            // Ters kayıt asıl işleme RESTRICT ile bağlıdır (ADR 0071): önce onlar.
            Transaction::where('user_id', $user->id)->whereNotNull('reverses_transaction_id')->delete();
            Transaction::where('user_id', $user->id)->delete();
            Project::where('user_id', $user->id)->delete();
            // Taksit planı karta (restrict) bağlıdır: hesaplardan önce silinir.
            InstallmentPlan::where('user_id', $user->id)->delete();
            // Kategori kuralı kategoriye (restrict) bağlıdır: kategorilerden önce silinir.
            TransactionRule::where('user_id', $user->id)->delete();
            // Otomatik birikim planı (çalışma kayıtları yabancı anahtarla gider) katkıdan, transferden ve hesaptan önce.
            GoalAutosave::where('user_id', $user->id)->delete();
            GoalContribution::where('user_id', $user->id)->delete();
            Goal::where('user_id', $user->id)->delete();
            Account::where('user_id', $user->id)->delete();
            // Denetim kaydı model düzeyinde değiştirilemez; hesapla birlikte sorguyla silinir.
            AuditLog::where('user_id', $user->id)->delete();
            Category::where('user_id', $user->id)->delete();
        });
    }

    /**
     * Hesabı ve bütün verisini tek veritabanı işleminde siler. Kullanıcı satırı
     * kilitlenir; $guard kilitli satırı alır ve false dönerse hiçbir şey
     * silinmez (ör. bu arada silme isteği iptal edildiyse).
     *
     * @param  (Closure(User): bool)|null  $guard
     * @return bool Hesap silindiyse true.
     */
    public function erase(User $user, ?Closure $guard = null): bool
    {
        $photo = null;

        $deleted = DB::transaction(function () use ($user, $guard, &$photo) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if ($locked === null || ($guard !== null && ! $guard($locked))) {
                return false;
            }

            $photo = $locked->profile_photo;
            $this->purgeData($locked);
            DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                ->where('email', $locked->email)->delete();
            $this->forgetFailedJobs($locked);
            $locked->delete();

            return true;
        });

        // Dosya, veritabanı işlemi kesinleştikten sonra silinir: işlem geri
        // alınırsa fotoğrafsız kalmış bir hesap oluşmaz.
        if ($deleted && $photo) {
            Storage::disk('public')->delete($photo);
        }

        return $deleted;
    }

    /**
     * Başarısız kuyruk işlerinin yükü (ör. gönderilemeyen e-posta) adresi
     * düz metin taşır; hesapla birlikte silinir. Kalan işler zamanlanmış
     * queue:prune-failed ile 7 günde temizlenir.
     */
    private function forgetFailedJobs(User $user): void
    {
        $table = (string) config('queue.failed.table', 'failed_jobs');
        $addresses = array_values(array_filter([$user->email, $user->pending_email]));
        if ($addresses === []) {
            return; // Boş koşul bütün tabloyu silerdi.
        }

        DB::table($table)->where(function ($query) use ($addresses) {
            foreach ($addresses as $address) {
                $like = '%'.addcslashes((string) $address, '%_'.chr(92)).'%';
                $query->orWhere('payload', 'like', $like);
            }
        })->delete();
    }
}
