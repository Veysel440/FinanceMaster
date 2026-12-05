<?php

namespace App\Services\Demo;

use App\Actions\Goals\RecordGoalContribution;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\IdempotencyKey;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo hesabının 6 aylık örnek verisi: hesaplar, gelir/gider, transferler,
 * bütçeler, hedefler ve bildirimler. Hem DemoSeeder (sabit demo hesabı) hem
 * de demo modunda ziyaretçiye açılan geçici hesaplar bunu kullanır.
 */
class DemoData
{
    /** Kullanıcının tüm finansal verisini yazar. Aynı tohum aynı veriyi üretir. */
    public function populate(User $user, int $seed = 2026): void
    {
        // Yerel üreteç: genel mt_rand durumunu bozmaz.
        $rng = new Randomizer(new Mt19937($seed));

        $default = fn (string $name) => Category::firstOrCreate(['name' => $name, 'is_default' => true, 'user_id' => null]);
        $own = fn (string $name) => Category::create(['name' => $name, 'user_id' => $user->id, 'is_default' => false]);

        $c = [
            'maas' => $default('Maaş'),
            'freelance' => $default('Freelance'),
            'market' => $default('Market'),
            'fatura' => $default('Fatura'),
            'eglence' => $default('Eğlence'),
            'kira' => $own('Kira'),
            'ulasim' => $own('Ulaşım'),
            'kafe' => $own('Kafe'),
            'saglik' => $own('Sağlık'),
        ];

        $try = fn (int|float $v) => Money::of(round($v, 2), Currency::TRY);
        $account = fn (string $name, string $type, Money $opening) => Account::create([
            'user_id' => $user->id, 'name' => $name, 'type' => $type, 'opening_balance' => $opening,
        ]);
        $a = [
            'banka' => $account('Maaş hesabı', 'bank', $try(24000)),
            'kart' => $account('Kredi kartı', 'credit_card', $try(0)),
            'nakit' => $account('Cüzdan', 'cash', $try(1500)),
            'birikim' => $account('Birikim', 'savings', $try(40000)),
            'dolar' => $account('Dolar hesabı', 'savings', Money::of('850.00', Currency::USD)),
        ];
        // Kategori → hangi hesaptan ödendiği.
        $paidFrom = [
            'maas' => 'banka', 'freelance' => 'banka', 'kira' => 'banka', 'fatura' => 'banka',
            'market' => 'kart', 'eglence' => 'kart', 'saglik' => 'kart', 'ulasim' => 'nakit', 'kafe' => 'nakit',
        ];

        $today = now();

        for ($i = 5; $i >= 0; $i--) {
            $month = $today->copy()->subMonthsNoOverflow($i)->startOfMonth();
            $lastDay = $i === 0 ? $today->day : $month->daysInMonth;
            $day = fn (int $d) => $month->copy()->day(min($d, $lastDay))->toDateString();
            $add = function (string $cat, string $type, float $amount, int $d, ?string $desc = null) use ($user, $c, $a, $paidFrom, $day) {
                Transaction::create([
                    'user_id' => $user->id, 'account_id' => $a[$paidFrom[$cat]]->id, 'category_id' => $c[$cat]->id,
                    'type' => $type, 'amount' => round($amount, 2), 'date' => $day($d), 'description' => $desc,
                ]);
            };
            $move = function (string $from, string $to, float $amount, int $d, string $desc) use ($user, $a, $day, $try, $lastDay) {
                if ($d > $lastDay) {
                    return;
                }
                Transfer::create([
                    'user_id' => $user->id, 'from_account_id' => $a[$from]->id, 'to_account_id' => $a[$to]->id,
                    'amount' => $try($amount), 'date' => $day($d), 'description' => $desc,
                ]);
            };

            $add('maas', 'income', 62000, 1, 'Aylık maaş');
            if ($i % 2 === 0) {
                $add('freelance', 'income', 8500 + $rng->getInt(0, 9000), 14, 'Web sitesi projesi');
            }

            $add('kira', 'expense', 18500, 2, 'Ev kirası');
            $add('fatura', 'expense', 1450 + $rng->getInt(0, 900), 8, 'Elektrik');
            $add('fatura', 'expense', 680 + $rng->getInt(0, 250), 9, 'Doğalgaz');
            $add('fatura', 'expense', 449.90, 12, 'İnternet');

            foreach ([3, 7, 11, 15, 19, 23, 27] as $d) {
                if ($d <= $lastDay) {
                    $add('market', 'expense', 900 + $rng->getInt(0, 1400) + $rng->getInt(0, 99) / 100, $d, 'Haftalık alışveriş');
                }
            }
            foreach ([5, 12, 18, 26] as $d) {
                if ($d <= $lastDay) {
                    $add('kafe', 'expense', 160 + $rng->getInt(0, 240), $d, 'Kahve ve tatlı');
                }
            }
            $add('ulasim', 'expense', 1300, 1, 'Aylık kart');
            $add('eglence', 'expense', 600 + $rng->getInt(0, 2600), 20, 'Sinema ve konser');
            if ($i === 3) {
                $add('saglik', 'expense', 3200, 16, 'Diş kontrolü');
            }

            // Transferler gelir/gider değildir: yalnızca hesap bakiyelerini değiştirir.
            $move('banka', 'birikim', 6000, 2, 'Aylık birikim');
            $move('banka', 'nakit', 2500, 4, 'ATM');
            $move('banka', 'kart', 9000 + $rng->getInt(0, 3000), 25, 'Kart borcu ödemesi');
        }

        $thisMonth = $today->copy()->startOfMonth()->toDateString();
        $budgets = [
            ['market', 9000], ['eglence', 1500], ['kafe', 900], ['fatura', 3500],
        ];
        foreach ($budgets as [$cat, $limit]) {
            Budget::create(['user_id' => $user->id, 'category_id' => $c[$cat]->id, 'amount' => $limit, 'month' => $thisMonth]);
        }
        Budget::create([
            'user_id' => $user->id, 'category_id' => $c['market']->id, 'amount' => 9000,
            'month' => $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
        ]);

        // Düzenli ödemeler: takvim, nakit akışı tahmini ve "Düzenli" sayfası boş kalmasın.
        // Kurallar ileri tarihten başlar; geçmiş tekrarlar yukarıda zaten işlem olarak var.
        $nextDay = fn (int $d) => $today->day < $d
            ? $today->copy()->day($d)->toDateString()
            : $today->copy()->addMonthNoOverflow()->day($d)->toDateString();
        $rule = function (string $cat, string $type, int|float $amount, int $d, string $desc) use ($user, $c, $a, $paidFrom, $nextDay, $try) {
            RecurringRule::create([
                'user_id' => $user->id, 'account_id' => $a[$paidFrom[$cat]]->id, 'category_id' => $c[$cat]->id,
                'type' => $type, 'amount' => $try($amount), 'description' => $desc,
                'frequency' => 'monthly', 'interval' => 1, 'start_date' => $nextDay($d),
            ]);
        };
        $rule('maas', 'income', 62000, 1, 'Aylık maaş');
        $rule('kira', 'expense', 18500, 2, 'Ev kirası');
        $rule('fatura', 'expense', 449.90, 12, 'İnternet');
        $rule('ulasim', 'expense', 1300, 1, 'Aylık kart');

        // Hedefler katkılarla dolar: açılış birikimi + son ayların düzenli katkıları.
        $contribute = app(RecordGoalContribution::class);
        $goal = function (string $title, int $target, int $months, int $opening, array $monthly) use ($user, $today, $contribute) {
            $g = new Goal(['title' => $title, 'target_amount' => $target, 'end_date' => $today->copy()->addMonths($months)->toDateString()]);
            $g->user_id = $user->id;
            $g->current_amount = Money::zero(Currency::from($user->currency));
            $g->save();

            $contribute->add($g, ['amount' => $opening, 'date' => $today->copy()->subMonths(6)->toDateString(), 'is_opening' => true]);
            foreach ($monthly as $ago => $amount) {
                $contribute->add($g, ['amount' => $amount, 'date' => $today->copy()->subMonthsNoOverflow($ago)->startOfMonth()->addDays(4)->min($today)->toDateString()]);
            }
        };
        // Toplamlar eskisiyle aynı: 78.500 / 23.400 / 45.000.
        $goal('Acil durum fonu', 120000, 8, 62000, [2 => 5500, 1 => 5500, 0 => 5500]);
        $goal('Japonya seyahati', 85000, 12, 20000, [3 => 2000, 1 => 1400]);
        $goal('Yeni dizüstü', 45000, 2, 36000, [2 => 3000, 1 => 3000, 0 => 3000]);

        $notify = function (string $title, string $body, Carbon $at, bool $read) use ($user) {
            $user->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'demo',
                'data' => ['title' => $title, 'body' => $body],
                'read_at' => $read ? $at : null, 'created_at' => $at, 'updated_at' => $at,
            ]);
        };
        $notify('Aylık finansal özet', 'Geçen ay gelirin bütçeni rahatça karşıladı; tasarruf oranın %21.', $today->copy()->startOfMonth()->setTime(8, 0), true);
        $notify('Bütçe limitine yaklaşıldı', 'Kafe bütçenin %80\'ini kullandın.', $today->copy()->subDays(3)->setTime(19, 12), false);
        $notify('Bütçe limiti aşıldı', 'Eğlence bütçen aşıldı.', $today->copy()->subDay()->setTime(21, 40), false);

        // Örnek veri eşik uyarısı üretmemeli: bildirimler yukarıda hazır yazıldı.
        BudgetAlert::query()->whereIn('budget_id', Budget::where('user_id', $user->id)->pluck('id'))->delete();
    }

    /**
     * Kullanıcının bütün verisini siler; $deleteUser ise kullanıcıyı da.
     * Sıra yabancı anahtarlara göredir: tablolar birbirine de bağlı olduğundan
     * kullanıcıdan başlayan basamaklı silmeye bırakılmaz.
     */
    public function purge(User $user, bool $deleteUser = false): void
    {
        DB::transaction(function () use ($user, $deleteUser) {
            $user->notifications()->delete();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            IdempotencyKey::where('user_id', $user->id)->delete();
            BudgetAlert::query()->whereIn('budget_id', Budget::where('user_id', $user->id)->select('id'))->delete();
            Budget::where('user_id', $user->id)->delete();
            Transfer::where('user_id', $user->id)->delete();
            RecurringRule::where('user_id', $user->id)->delete();
            Transaction::where('user_id', $user->id)->delete();
            GoalContribution::where('user_id', $user->id)->delete();
            Goal::where('user_id', $user->id)->delete();
            Account::where('user_id', $user->id)->delete();
            // Denetim kaydı model düzeyinde değiştirilemez; burada sorguyla temizlenir.
            AuditLog::where('user_id', $user->id)->delete();
            Category::where('user_id', $user->id)->delete();

            if ($deleteUser) {
                $user->delete();
            }
        });
    }
}
