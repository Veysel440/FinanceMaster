<?php

namespace Database\Seeders;

use App\Actions\Goals\RecordGoalContribution;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Goal;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Arayüzü denemek için demo hesap ve 6 aylık örnek veri.
 * Yalnızca yerel/demo ortam içindir; tekrar çalıştırılınca demo verisini sıfırlar.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Giriş: demo@financemaster.test / demo-hesap-2026
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@financemaster.test';

    public const PASSWORD = 'demo-hesap-2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->warn('DemoSeeder canlı ortamda çalıştırılmaz.');

            return;
        }

        mt_srand(2026); // Her çalıştırmada aynı veri.

        $user = User::updateOrCreate(
            ['email' => self::EMAIL],
            ['name' => 'Deniz Yılmaz', 'password' => self::PASSWORD, 'currency' => 'TRY', 'locale' => 'tr'],
        );

        // Demo verisini temizle (sıra yabancı anahtarlara göre).
        $user->notifications()->delete();
        Budget::where('user_id', $user->id)->delete();
        Transfer::where('user_id', $user->id)->delete();
        RecurringRule::where('user_id', $user->id)->delete();
        Transaction::where('user_id', $user->id)->delete();
        Account::where('user_id', $user->id)->delete();
        // Denetim kaydı model düzeyinde değiştirilemez; demo sıfırlaması sorguyla temizler.
        AuditLog::where('user_id', $user->id)->delete();
        Goal::where('user_id', $user->id)->delete();
        Category::where('user_id', $user->id)->delete();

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
                $add('freelance', 'income', 8500 + mt_rand(0, 9000), 14, 'Web sitesi projesi');
            }

            $add('kira', 'expense', 18500, 2, 'Ev kirası');
            $add('fatura', 'expense', 1450 + mt_rand(0, 900), 8, 'Elektrik');
            $add('fatura', 'expense', 680 + mt_rand(0, 250), 9, 'Doğalgaz');
            $add('fatura', 'expense', 449.90, 12, 'İnternet');

            foreach ([3, 7, 11, 15, 19, 23, 27] as $d) {
                if ($d <= $lastDay) {
                    $add('market', 'expense', 900 + mt_rand(0, 1400) + mt_rand(0, 99) / 100, $d, 'Haftalık alışveriş');
                }
            }
            foreach ([5, 12, 18, 26] as $d) {
                if ($d <= $lastDay) {
                    $add('kafe', 'expense', 160 + mt_rand(0, 240), $d, Str::of('Kahve ve tatlı')->toString());
                }
            }
            $add('ulasim', 'expense', 1300, 1, 'Aylık kart');
            $add('eglence', 'expense', 600 + mt_rand(0, 2600), 20, 'Sinema ve konser');
            if ($i === 3) {
                $add('saglik', 'expense', 3200, 16, 'Diş kontrolü');
            }

            // Transferler gelir/gider değildir: yalnızca hesap bakiyelerini değiştirir.
            $move('banka', 'birikim', 6000, 2, 'Aylık birikim');
            $move('banka', 'nakit', 2500, 4, 'ATM');
            $move('banka', 'kart', 9000 + mt_rand(0, 3000), 25, 'Kart borcu ödemesi');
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

        BudgetAlert::query()->whereIn('budget_id', Budget::where('user_id', $user->id)->pluck('id'))->delete();

        $this->command->info('Demo hesabı hazır: '.self::EMAIL);
    }
}
