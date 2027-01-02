<?php

namespace App\Services\Demo;

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Installments\SaveInstallmentPlan;
use App\Actions\Recurring\GenerateRecurringTransactions;
use App\Actions\Recurring\SettleOccurrence;
use App\Actions\Rules\SaveTransactionRule;
use App\Actions\Transactions\SyncTransactionSplits;
use App\Domain\Budget\RolloverMode;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Domain\Portfolio\Trade;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\EmergencyFundSetting;
use App\Models\FinancialHealthSnapshot;
use App\Models\Goal;
use App\Models\PersonalDebt;
use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\SalaryEntry;
use App\Models\SpendingPlanSetting;
use App\Models\SubscriptionDetail;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Services\Cards\CardLedger;
use App\Services\Categorization\ExpenseClasses;
use App\Services\CategoryService;
use App\Services\Circles\SavingsCircles;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use App\Services\Market\RateHistory;
use App\Services\NetWorth\ItemKind;
use App\Services\NetWorth\NetWorthItems;
use App\Services\Planning\Scenarios\ChangeKind;
use App\Services\Planning\Scenarios\Scenarios;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Reconciliation\Reconciliations;
use App\Services\Users\AccountEraser;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo hesabının 6 aylık örnek verisi: hesaplar, gelir/gider, transferler,
 * bütçeler, hedefler ve bildirimler. Hem DemoSeeder (sabit demo hesabı) hem
 * de demo modunda ziyaretçiye açılan geçici hesaplar bunu kullanır.
 */
class DemoData
{
    public function __construct(private AccountEraser $eraser, private SyncTransactionSplits $splits) {}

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
        $account = fn (string $name, string $type, Money $opening, array $card = []) => Account::create([
            'user_id' => $user->id, 'name' => $name, 'type' => $type, 'opening_balance' => $opening, ...$card,
        ]);
        $a = [
            'banka' => $account('Maaş hesabı', 'bank', $try(24000)),
            'kart' => $account('Kredi kartı', 'credit_card', $try(0), ['statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => $try(85000)]),
            'kart2' => $account('Alışveriş kartı', 'credit_card', $try(0), ['statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => $try(40000)]),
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
                    // Ayda bir market fişinde ilaç da var: bölünmüş kayıt örneği (ADR 0038).
                    if ($d === 7) {
                        $receipt = Transaction::where('user_id', $user->id)->latest('id')->firstOrFail();
                        $this->splits->handle($receipt, [['category_id' => $c['saglik']->id, 'amount' => '240.00']]);
                    }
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

        // Devreden bütçe örneği (ADR 0041): diş tedavisinin aşımı sonraki aylardan düşülür.
        foreach ([4, 3, 2, 1, 0] as $back) {
            Budget::create([
                'user_id' => $user->id, 'category_id' => $c['saglik']->id, 'amount' => 1100,
                'month' => $today->copy()->subMonthsNoOverflow($back)->startOfMonth()->toDateString(),
            ]);
        }
        (new BudgetRollover)->forceFill([
            'user_id' => $user->id, 'category_id' => $c['saglik']->id, 'currency' => 'TRY', 'mode' => RolloverMode::Both,
            'starts_month' => $today->copy()->subMonthsNoOverflow(4)->startOfMonth()->toDateString(),
        ])->save();

        // Örnek geçmiş: gerçek hesapta bu kayıtları ayda bir finance:record-health yazar.
        foreach ([[71, 100, 62, 21, 100, 60, 75], [71, 100, 60, 24, 100, 50, 75], [73, 100, 58, 27, 100, 60, 85], [74, 100, 57, 30, 100, 60, 85], [76, 100, 56, 33, 100, 70, 90], [77, 100, 55, 36, 100, 70, 90]] as $i => [$score, $flow, $debt, $reserve, $saving, $budget, $payment]) {
            FinancialHealthSnapshot::create([
                'user_id' => $user->id, 'currency' => 'TRY', 'month' => $today->copy()->startOfMonth()->subMonths(6 - $i)->toDateString(), 'version' => config('financial_health.version'), 'score' => $score, 'coverage' => 100,
                'components' => ['cash_flow' => $flow, 'debt_load' => $debt, 'emergency_fund' => $reserve, 'savings_rate' => $saving, 'budget_discipline' => $budget, 'payment_regularity' => $payment],
            ]);
        }
        EmergencyFundSetting::create(['user_id' => $user->id, 'currency' => 'TRY', 'target_months' => 6, 'monthly_minor' => 400000]);
        SpendingPlanSetting::create(['user_id' => $user->id, 'currency' => 'TRY', 'reserve_minor' => 500000]);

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
        // Üçüncü kira yılına 20 gün var (ADR 0085).
        Rent::create(['user_id' => $user->id, 'recurring_rule_id' => RecurringRule::where('user_id', $user->id)->where('description', 'Ev kirası')->value('id'), 'started_on' => $today->copy()->addDays(20)->subYearsNoOverflow(2)->toDateString()]);
        $rule('fatura', 'expense', 449.90, 12, 'İnternet');
        $rule('ulasim', 'expense', 1300, 1, 'Aylık kart');

        // Abonelik (son ödemesi zamlı) ve son tutarı beklenen su faturası (ADR 0054).
        $recent = function (string $cat, array $amounts, string $desc, bool $varies) use ($user, $c, $a, $paidFrom, $today, $try) {
            $start = $today->copy()->subDays(3)->subMonthsNoOverflow(2);
            $recurring = RecurringRule::create([
                'user_id' => $user->id, 'account_id' => $a[$paidFrom[$cat]]->id, 'category_id' => $c[$cat]->id,
                'type' => 'expense', 'amount' => $try($amounts[0]), 'amount_varies' => $varies, 'description' => $desc,
                'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start->toDateString(),
                'cancel_by' => $varies ? null : $today->copy()->addDays(20)->toDateString(),
            ]);
            foreach ($amounts as $i => $amount) {
                $due = $recurring->occurrence($i)->toDateString();
                app(SettleOccurrence::class)->pay($user->id, $recurring->id, $due, (string) $amount, $due);
            }
            app(GenerateRecurringTransactions::class)->handle($recurring->refresh());
        };
        $recent('eglence', ['229.99', '229.99', '289.99'], 'Dizi aboneliği', false);
        $recent('fatura', ['310.40', '356.10'], 'Su faturası', true);
        SubscriptionDetail::create(['user_id' => $user->id, 'recurring_rule_id' => RecurringRule::where('user_id', $user->id)->where('description', 'Dizi aboneliği')->value('id'), 'usage' => 'sometimes', 'importance' => 'low', 'alternative_minor' => 249900, 'alternative_period' => 'yearly']);

        // Senaryo: "Senaryolar" sayfası boş kalmasın; maaş kuralını ve büyük bir alışverişi kullanır.
        $scenarios = app(Scenarios::class);
        $scenarios->create($user->id, 'İşten ayrılırsam', 'TRY', 'job_loss');
        $scenarios->addChange($scenarios->create($user->id, 'Araba alırsam', 'TRY', 'blank'), [
            'kind' => ChangeKind::OnceOut, 'label' => 'Peşinat', 'amount_minor' => 25000000, 'starts_on' => $today->copy()->addMonthsNoOverflow(3)->toDateString(),
        ]);

        // Hesaplar altı aydır var; net varlık geçmişi bugün başlamış görünmesin.
        Account::where('user_id', $user->id)->update(['created_at' => $today->copy()->subMonthsNoOverflow(6)]);
        $netWorth = app(NetWorthItems::class);
        $car = $netWorth->create($user->id, ['name' => 'Araba', 'kind' => ItemKind::Vehicle, 'currency' => 'TRY'], $today->copy()->subMonthsNoOverflow(5)->toDateString(), 78000000);
        $netWorth->setValue($car, $today->copy()->subMonthsNoOverflow(2)->toDateString(), 81000000);
        $loan = $netWorth->create($user->id, ['name' => 'Taşıt kredisi', 'kind' => ItemKind::Loan, 'currency' => 'TRY'], $today->copy()->subMonthsNoOverflow(5)->toDateString(), 24000000);
        foreach ([4, 3, 2, 1] as $ago) {
            $netWorth->setValue($loan, $today->copy()->subMonthsNoOverflow($ago)->toDateString(), 24000000 - (5 - $ago) * 1500000);
        }

        // Portföy: fiyatlar bugünkünden geriye doğru; hiç kur yoksa sabit değerler (TL'nin on binde biri).
        $portfolio = app(PortfolioTrades::class);
        $history = app(RateHistory::class);
        $trade = function (MarketSymbol $symbol, string $side, int $units, int $fallback, int $percent, int $ago, ?string $account = null, int $fee = 0, ?string $note = null) use ($portfolio, $history, $today, $user, $a) {
            $now = $history->on($symbol->value, $today->toDateString())['price'] ?? $fallback;
            $portfolio->create($user->id, [
                'symbol' => $symbol, 'side' => $side, 'traded_on' => $today->copy()->subMonthsNoOverflow($ago)->toDateString(),
                'quantity' => $units * Trade::UNIT, 'price' => intdiv($now * $percent, 100), 'fee_minor' => $fee, 'note' => $note,
            ], $account === null ? null : $a[$account]->id);
        };
        $trade(MarketSymbol::Quarter, 'buy', 4, 98870000, 84, 5, note: 'Düğün hediyesi');
        $trade(MarketSymbol::Usd, 'buy', 300, 513032, 92, 4);
        $trade(MarketSymbol::Gold, 'buy', 1, 60645100, 95, 2, 'banka', 5000);
        $trade(MarketSymbol::Quarter, 'sell', 1, 98870000, 97, 1, 'banka');

        // Taksitli alışverişler: kart ekranı, taksit takvimi ve nakit akışı boş kalmasın.
        // Geçmiş taksitler plan açılırken yazılır; kalanlar zamanlayıcıyla düşer.
        $c['elektronik'] = $own('Elektronik');
        $c['ev'] = $own('Ev');
        $installments = app(SaveInstallmentPlan::class);
        $plan = fn (string $card, string $cat, int|float $amount, int $count, int $daysAgo, string $desc) => $installments->create($user->id, [
            'account_id' => $a[$card]->id, 'category_id' => $c[$cat]->id, 'amount' => $amount,
            'installment_count' => $count, 'purchase_date' => $today->copy()->subDays($daysAgo)->toDateString(), 'description' => $desc,
        ]);
        $plan('kart', 'elektronik', 54000, 12, 95, 'Telefon');
        // Garanti ve iade takibi: iadesi süren bir ürün ve taksitle alınan telefon (ADR 0086).
        Warranty::create(['user_id' => $user->id, 'transaction_id' => Transaction::where('user_id', $user->id)->where('description', 'like', 'Telefon%')->orderBy('installment_number')->value('id'), 'name' => 'Telefon', 'online' => false, 'delivered_on' => $today->copy()->subDays(95)->toDateString(), 'warranty_months' => 24]);
        Warranty::create(['user_id' => $user->id, 'name' => 'Kulaklık', 'online' => true, 'delivered_on' => $today->copy()->subDays(10)->toDateString(), 'warranty_months' => 24]);
        // Araç (ADR 0089): trafik sigortasına az kaldı.
        Vehicle::create(['user_id' => $user->id, 'name' => 'Araba', 'mtv_minor' => 285000, 'inspection_on' => $today->copy()->addMonths(9)->toDateString(), 'insurance_on' => $today->copy()->addDays(18)->toDateString(), 'casco_on' => $today->copy()->addMonths(5)->toDateString()]);
        // Maaş ve vergi dilimi (ADR 0100): ocakta net yaklaşık 62.000 TL.
        SalaryEntry::create(['user_id' => $user->id, 'month' => $today->copy()->startOfYear()->toDateString(), 'kind' => SalaryEntry::SALARY, 'gross_minor' => 78_600_00]);
        // Zekât (ADR 0102): geçen yılınki kesinleşti, bir kısmı verildi; yeni güne iki ay var.
        ZakatSetting::create(['user_id' => $user->id, 'started_on' => $today->copy()->subDays(648)->toDateString()]);
        ZakatYear::create(['user_id' => $user->id, 'due_on' => $today->copy()->subDays(294)->toDateString(), 'recorded_on' => $today->copy()->subDays(294)->toDateString(), 'nisab_minor' => 450_000_00, 'assets_minor' => 520_000_00, 'debts_minor' => 40_000_00, 'amount_minor' => 12_000_00]);
        foreach ([['zakat', 9_000_00, 290, 'Komşu'], ['fitre', 960_00, 280, null], ['sadaka', 500_00, 20, null]] as [$kind, $minor, $ago, $note]) {
            ZakatPayment::create(['user_id' => $user->id, 'kind' => $kind, 'paid_on' => $today->copy()->subDays($ago)->toDateString(), 'amount_minor' => $minor, 'note' => $note]);
        }
        // Vadeli hesap (ADR 0095): vadesine on gün kaldı.
        TermDeposit::create(['user_id' => $user->id, 'bank' => 'Birikim Bankası', 'currency' => 'TRY', 'principal_minor' => 150_000_00, 'rate' => 3800, 'opened_on' => $today->copy()->subDays(22)->toDateString(), 'matures_on' => $today->copy()->addDays(10)->toDateString()]);
        // Gün takibi (ADR 0093): on kişilik çeyrek günü, sıra iki ay sonra.
        $circles = app(SavingsCircles::class);
        $circle = $circles->save($user->id, ['name' => 'Komşular altın günü', 'asset' => 'quarter', 'quantity' => 10_000, 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => $today->copy()->subMonthsNoOverflow(3)->addDays(6)->toDateString()], 10, [6]);
        $circles->markMissed($circle, CarbonImmutable::instance($today)->startOfDay());
        $plan('kart2', 'ev', 21600, 6, 40, 'Buzdolabı');
        $plan('kart', 'eglence', 7450, 3, 8, 'Tatil uçak bileti');

        // Kart borcu, bütün harcamalar yazıldıktan sonra ekstre tutarı kadar ödenir: kart artıya geçmez.
        $this->payStatements($user, $a['banka'], $a['kart'], 22, 'Kart borcu ödemesi');
        $this->payStatements($user, $a['banka'], $a['kart2'], 12, 'Alışveriş kartı ödemesi');

        // Gider sınıfları; "Ev" ve "Elektronik" bilerek seçilmemiş kalır.
        app(ExpenseClasses::class)->save($user->id, [
            $c['kira']->id => 'mandatory_fixed', $c['market']->id => 'mandatory_variable', $c['fatura']->id => 'mandatory_variable',
            $c['ulasim']->id => 'mandatory_variable', $c['saglik']->id => 'mandatory_variable',
            $c['eglence']->id => 'optional_variable', $c['kafe']->id => 'optional_variable',
        ]);

        // Kredi ve elden borçlar: geçmiş taksitler ödenmiş sayılır, hesap bakiyesi değişmez.
        $first = $today->copy()->startOfDay()->subMonthsNoOverflow(7)->addDays(6);
        app(Loans::class)->create($user->id, [
            'account_id' => $a['banka']->id, 'category_id' => app(CategoryService::class)->loanInterest($user->id)->id, 'name' => 'İhtiyaç kredisi', 'currency' => 'TRY',
            'principal_minor' => 15000000, 'installment_minor' => 859000, 'installment_count' => 24, 'paid_count' => 7,
            'opened_on' => $first->copy()->subMonthNoOverflow()->toDateString(), 'first_due_on' => $first->toDateString(),
        ], null, null);
        $people = app(PersonalDebts::class);
        $person = fn (string $direction, string $name, int $minor, int $ago, int $dueIn, ?string $note = null) => $people->create($user->id, [
            'person' => $name, 'direction' => $direction, 'amount_minor' => $minor, 'currency' => 'TRY',
            'opened_on' => $today->copy()->subDays($ago)->toDateString(), 'due_on' => $today->copy()->addDays($dueIn)->toDateString(), 'note' => $note,
        ], null);
        $people->pay($person(PersonalDebt::LENT, 'Elif', 800000, 40, 12, 'Taşınma masrafı'), 300000, $today->copy()->subDays(9)->toDateString(), null);
        $person(PersonalDebt::BORROWED, 'Mert', 250000, 15, 20);

        // Projeler (ADR 0066): süren ev giderleri ve bitmiş bir tedavi. Var olan işlemler bağlanır, tutarlar değişmez.
        $project = fn (string $name, string $kind, array $dates = []) => Project::create(['user_id' => $user->id, 'name' => $name, 'kind' => $kind, ...$dates])->id;
        $home = ['project_id' => $project('Ev', Project::ONGOING, ['budget_minor' => 4000000, 'budget_currency' => 'TRY'])];
        Transaction::where('user_id', $user->id)->whereIn('category_id', [$c['kira']->id, $c['fatura']->id])->update($home);
        RecurringRule::where('user_id', $user->id)->whereIn('category_id', [$c['kira']->id, $c['fatura']->id])->update($home);
        $dentist = Transaction::where('user_id', $user->id)->where('description', 'Diş kontrolü')->firstOrFail();
        $dentist->update(['project_id' => $project('Diş tedavisi', Project::LIMITED, ['starts_on' => $dentist->date->toDateString(), 'ends_on' => $dentist->date->copy()->addDays(6)->toDateString()])]);

        // Kategori kuralları: ekstre içe aktarılırken banka metinleri kendiliğinden
        // kategorilenir ve temizlenir ("MIGROS SANAL 1234" → "Migros").
        $rules = app(SaveTransactionRule::class);
        $rules->create($user->id, ['name' => 'Market zincirleri', 'match_type' => 'contains', 'pattern' => 'migros', 'type' => 'expense', 'category_id' => $c['market']->id, 'rename_to' => 'Migros', 'priority' => 10]);
        $rules->create($user->id, ['name' => 'Elektrik faturası', 'match_type' => 'contains', 'pattern' => 'elektrik', 'type' => 'expense', 'category_id' => $c['fatura']->id, ...$home, 'priority' => 20]);
        $rules->create($user->id, ['name' => 'Küçük kahve harcamaları', 'match_type' => 'starts_with', 'pattern' => 'kahve', 'type' => 'expense', 'amount_max' => '500', 'category_id' => $c['kafe']->id, 'priority' => 30]);

        // Mutabakat: maaş hesabı bugün bankayla tutuyor, cüzdanda sayılan para 45 TL eksik.
        $reconciliations = app(Reconciliations::class);
        $day = BusinessDate::todayString();
        $reconciliations->start($a['banka'], $day, $reconciliations->bookBalance($a['banka'], $day));
        $reconciliations->start($a['nakit'], $day, $reconciliations->bookBalance($a['nakit'], $day) - 4500);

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

    /** Son altı ayın kesilmiş ekstrelerini, her ayın $day'inde ve ekstre tutarı kadar öder. */
    private function payStatements(User $user, Account $from, Account $card, int $day, string $description): void
    {
        $today = BusinessDate::today();
        $cycle = $card->statementCycle() ?? throw new LogicException('Demo kartının kesim günü olmalı.');
        $ledger = CardLedger::load([$card->id], $today->subMonthsNoOverflow(7), $today);

        for ($i = 5; $i >= 0; $i--) {
            $paidOn = $today->startOfMonth()->subMonths($i)->day($day);
            $closing = $cycle->lastClosing($paidOn);
            $charged = $ledger->charged($card->id, $cycle->periodStart($closing), $closing);
            if ($paidOn > $today || $charged === 0) {
                continue;
            }
            Transfer::create([
                'user_id' => $user->id, 'from_account_id' => $from->id, 'to_account_id' => $card->id,
                'amount' => Money::ofMinor($charged, $card->opening_balance->currency), 'date' => $paidOn->toDateString(), 'description' => $description,
            ]);
        }
    }

    /**
     * Kullanıcının bütün verisini siler; $deleteUser ile hesabın kendisini de.
     * Gerçek hesap silmeyle aynı servisi kullanır.
     */
    public function purge(User $user, bool $deleteUser = false): void
    {
        $deleteUser ? $this->eraser->erase($user) : $this->eraser->purgeData($user);
    }
}
