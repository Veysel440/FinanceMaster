<?php

namespace Tests\Feature\Web;

use App\Domain\Deposit\DepositRules;
use App\Domain\Pension\PensionRules;
use App\Domain\Rent\RentTax;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\NetWorthItem;
use App\Models\PensionContract;
use App\Models\PersonalDebt;
use App\Models\PortfolioTrade;
use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\RentalHome;
use App\Models\RentTaxAnswer;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Models\Scenario;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\User;
use App\Services\Cards\TrackedPayoff;
use App\Services\Circles\SavingsCircles;
use App\Services\Demo\DemoData;
use App\View\MarketRateText;
use App\View\MoneyFormatter;
use App\View\PrivateText;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gizlilik modu: oturum isteyen her GET sayfası dolaşılır ve hiçbirinde tutar
 * aranır. Sayfalar yol listesinden okunur; yeni sayfa kendiliğinden kapsanır,
 * yeni bir yol parametresi ise örneği yazılana dek testi düşürür.
 */
class PrivacyLeakTest extends TestCase
{
    use RefreshDatabase;

    /** Kullanıcının bir kaydı düzeltmek için açtığı formlar: yalnızca alanların değeri görünebilir. */
    private const EDIT_PAGES = ['transactions.edit', 'portfolio.edit'];

    /** Günün piyasa fiyatları (TL'nin on binde biri). */
    private const MARKET = ['usd' => 513032, 'gold' => 60645100, 'quarter' => 98870000];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['stocks.enabled' => true]);   // kapalıyken hisse sayfası 404 verir, taranmazdı
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'name' => 'Deneme Kullanıcı']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function notify(string $title, string $body): void
    {
        $this->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['title' => $title, 'body' => $body, 'url' => '/budgets']]);
    }

    /** @return array<string, string> yol parametresi => örnek kimlik */
    private function samples(): array
    {
        $id = fn (string $model) => (string) $model::where('user_id', $this->user->id)->orderBy('id')->firstOrFail()->getKey();

        return [
            // Cüzdan: demo verisinde 45 TL farkla açık kalan mutabakat.
            'account' => (string) DB::table('reconciliations')->whereNull('completed_at')->value('account_id'),
            // İade sayfası yalnızca iade edilebilen harcamada açılır.
            'transaction' => (string) Transaction::where('user_id', $this->user->id)->orderBy('id')->get()->firstOrFail(fn (Transaction $t) => $t->isRefundable())->id,
            'goal' => $id(Goal::class),
            'item' => $id(NetWorthItem::class),
            'scenario' => $id(Scenario::class),
            'loan' => (string) DB::table('loans')->where('user_id', $this->user->id)->value('id'),
            'debt' => $id(PersonalDebt::class),
            'project' => $id(Project::class),
            'trade' => $id(PortfolioTrade::class),
            'rule' => $id(TransactionRule::class),
        ];
    }

    /** @return array<string, string> yol adı => adres */
    private function pages(): array
    {
        $samples = $this->samples();
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $name = (string) $route->getName();
            $parameters = [];
            foreach ($route->parameterNames() as $parameter) {
                $this->assertArrayHasKey($parameter, $samples, "{$name}: '{$parameter}' için örnek kayıt ekle.");
                $parameters[$parameter] = $samples[$parameter];
            }
            $pages[$name] = route($name, $parameters, false);
        }

        return $pages;
    }

    /** @return list<string> para biçiminde yazılmış sayılar, kuruş değerleri ve kişi adları */
    private function leaks(string $html): array
    {
        // Tutar olmayanlar: simge yolları, sınıf adları, tarih, "0,00" yer tutucusu, dil seçimindeki biçim örneği.
        $html = (string) preg_replace([
            '/\s(?:d|class)="[^"]*"/', '/\b\d{2}\.\d{2}\.20\d{2}\b/', '/(?<![\d.,])0[.,]00(?!\d)/', '/1\.299,99 ₺|₺1,299\.99/u',
        ], '', $html);
        // Her çizimde değişen kimlik ve belirteçler: içlerindeki haneler rastgele bir tutara denk gelebilir.
        $html = (string) preg_replace([
            '/\b[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\b/', '/(name="(?:_token|_once)" value=")[A-Za-z0-9]{40}(?=")/', '/\snonce="[^"]*"/',
        ], ['', '$1', ''], $html);
        // Kavramlar sayfasındaki örnekler sabit metindir, kimsenin tutarı değildir.
        $html = str_replace(array_map(e(...), array_column(__('stocks.terms.items'), 'example')), '', $html);
        // Kart borcu planında yasal sınırları anlatan sabit metin.
        $html = str_replace(array_map(e(...), [__('cards.payoff.methodMinimum'), ...(array) preg_split('/:(?:low|mid|high)/', __('cards.payoff.methodRate'))]), '', $html);
        // Piyasa fiyatı herkese açıktır; portföyde görünür kalır.
        $html = str_replace(array_map(fn (int $price) => MarketRateText::price($price, app()->getLocale()), self::MARKET), '', $html);
        // Kira beyanının yasal tutarları ve mevduat güvencesi herkese aynıdır.
        $legal = [(int) PensionRules::yearly(0, 2027)['cap'], DepositRules::guarantee(2026)['limit'], DepositRules::guarantee(2027)['limit'], RentTax::exemption(2026), RentTax::limit(2026), (int) RentTax::estimate(2026, 0, true)['stamp']];
        $html = str_replace(array_map(fn (int $minor) => MoneyFormatter::format($minor, 'TRY', app()->getLocale(), false), $legal), '', $html);
        // Borsa rehberindeki temettü beyan sınırı da yasaldır; tutar değil cümle çıkarılır.
        $public = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', app()->getLocale(), false);
        $html = str_replace(array_map(fn (int $year) => e(__('stocks.guide.limit.year', ['year' => $year, 'limit' => $public(RentTax::secondBracket($year)), 'gross' => $public(RentTax::secondBracket($year) * 2)])), RentTax::years()), '', $html);
        preg_match_all('/(?<![\d.,%\/-])\d{1,3}(?:(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d*[.,]\d{2})(?![\d%])|[₺$€]\s?\d[\d.,]*|\d[\d.,]*\s?(?:₺|€|TL\b|TRY\b)/u', $html, $formatted);
        preg_match_all('/(?<![\d#])(?:'.implode('|', $this->rawAmounts()).')(?!\d)/', $html, $raw);
        preg_match_all('/\b(?:Elif|Mert)\b/u', $html, $names);

        return array_values(array_unique([...$formatted[0], ...$raw[0], ...$names[0]]));
    }

    private static function withoutFieldValues(string $html): string
    {
        return (string) preg_replace('/(<input\b[^>]*?)\svalue="[^"]*"/u', '$1', $html);
    }

    /** @var list<int>|null */
    private ?array $raw = null;

    /** @return list<int> bütün *_minor sütunlarındaki değerler: kuruş ve tam lira */
    private function rawAmounts(): array
    {
        if ($this->raw !== null) {
            return $this->raw;
        }
        $columns = DB::select("select table_name as t, column_name as c from information_schema.columns where table_schema = database() and column_name like '%\\_minor'");
        $this->assertNotEmpty($columns);
        $values = [];
        foreach ($columns as $column) {
            foreach (DB::table($column->t)->whereNotNull($column->c)->distinct()->pluck($column->c) as $minor) {
                array_push($values, abs((int) $minor), intdiv(abs((int) $minor), 100));
            }
        }

        // Kısa sayılar kimlik, yıl ve gün sayısıyla karışır.
        return $this->raw = array_values(array_unique(array_filter($values, fn (int $v) => $v >= 10000)));
    }

    private function seedEverything(): void
    {
        foreach (self::MARKET as $symbol => $price) {
            DB::table('market_rate_days')->insert(['symbol' => $symbol, 'day' => '2026-12-10', 'buy' => $price]);
        }
        app(DemoData::class)->populate($this->user, 11);

        $goal = Goal::where('user_id', $this->user->id)->orderBy('id')->firstOrFail();
        (new GoalAutosave)->forceFill([
            'user_id' => $this->user->id, 'goal_id' => $goal->id, 'mode' => GoalAutosave::FIXED, 'amount_minor' => 765432, 'day' => 5, 'next_run_on' => '2027-01-05',
        ])->save();
        // Kartlar'da izlenen borçtan çıkış planı.
        $this->assertTrue(app(TrackedPayoff::class)->save($this->user->id, 98765400, [], 'rate', CarbonImmutable::today()));
        TransactionRule::where('user_id', $this->user->id)->update(['amount_min_minor' => 1234567]);

        // Vergisi hesaplanan kira beyanı ve gerçek gideri.
        $home = RentalHome::create(['user_id' => $this->user->id, 'name' => 'Daire', 'share_part' => 1, 'share_whole' => 2]);
        $home->totals()->create(['year' => 2026, 'amount_minor' => 72_345_600]);
        $home->expenses()->create(['user_id' => $this->user->id, 'kind' => 'repair', 'spent_on' => '2026-06-01', 'amount_minor' => 10_876_500]);
        RentTaxAnswer::create(['user_id' => $this->user->id, 'year' => 2026, 'business' => false, 'over_limit' => false, 'other_income' => false]);

        // Para günü: hisse tutarı, alacak ve sıradaki kişinin adı.
        $circle = app(SavingsCircles::class)->save($this->user->id, ['name' => 'Para günü', 'asset' => 'try', 'quantity' => 76_543_2100, 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => CarbonImmutable::today()->subMonths(2)->toDateString()], 6, [5]);
        $circle->rounds()->update(['person' => 'Elif']);
        app(SavingsCircles::class)->markMissed($circle, CarbonImmutable::today());

        // Maaş: zam, ikramiye ve iş değişikliği.
        foreach ([[1, 'salary', 9_876_543, false], [6, 'extra', 8_765_432, false], [8, 'salary', 40_987_654, true]] as [$month, $kind, $gross, $newJob]) {
            SalaryEntry::updateOrCreate(['user_id' => $this->user->id, 'month' => CarbonImmutable::create(CarbonImmutable::today()->year, $month)->toDateString(), 'kind' => $kind], ['gross_minor' => $gross, 'new_job' => $newJob]);
        }

        SalaryLink::create(['user_id' => $this->user->id, 'recurring_rule_id' => RecurringRule::where('user_id', $this->user->id)->where('type', 'income')->where('currency', 'TRY')->value('id'), 'previous_month' => true]);

        // Bireysel emeklilik: biri emekliliğe hak kazanmış, aylık katkı yıllık sınırı aşıyor.
        foreach ([null, CarbonImmutable::today()->toDateString()] as $retires) {
            PensionContract::create(['user_id' => $this->user->id, 'company' => 'Emeklilik', 'started_on' => '2020-05-05', 'retires_on' => $retires, 'monthly_minor' => 7_654_321, 'paid_minor' => 65_432_198, 'savings_minor' => 98_765_123, 'state_paid_minor' => 13_086_439, 'state_value_minor' => 21_987_654, 'valued_on' => CarbonImmutable::today()->toDateString()]);
        }

        // Vadeli hesaplar: biri güvence sınırını aşıyor, biri kapanmış.
        foreach ([[], ['closed_on' => CarbonImmutable::today()->toDateString(), 'received_minor' => 198_765_432]] as $state) {
            TermDeposit::create(['user_id' => $this->user->id, 'bank' => 'Banka', 'currency' => 'TRY', 'principal_minor' => 187_654_321, 'rate' => 4000, 'opened_on' => CarbonImmutable::today()->subDays(10)->toDateString(), 'matures_on' => CarbonImmutable::today()->addDays(22)->toDateString(), ...$state]);
        }

        // Eski ve yeni bütün cümle biçimleri.
        foreach (self::sentences() as [$sentence]) {
            $this->notify('Başlık 1.234,56 TRY', $sentence);
        }
    }

    #[DataProvider('locales')]
    public function test_no_page_writes_an_amount(string $locale): void
    {
        $this->user->forceFill(['locale' => $locale])->save();
        $this->seedEverything();
        $pages = $this->pages();
        $this->assertGreaterThan(25, count($pages));

        $leaks = [];
        foreach ($pages as $name => $url) {
            $response = $this->actingAs($this->user)->withCookie('privacy', 'on')->get($url);
            $this->assertSame(200, $response->status(), $url);
            $html = (string) $response->getContent();
            if (in_array($name, self::EDIT_PAGES, true)) {
                $html = self::withoutFieldValues($html);
            }
            $leaks[$name] = $this->leaks($html);
        }
        $this->assertSame([], array_filter($leaks));
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    public function test_the_scan_ignores_random_ids_but_not_amounts_next_to_them(): void
    {
        $this->raw = [22000];
        $token = str_repeat('a', 17).'22000'.str_repeat('b', 18);
        $random = '<script nonce="ab22000cd"></script><form action="/notifications/0f22000b-1a2b-4c3d-8e4f-a22000bcdef0/open">'
            .'<input type="hidden" name="_token" value="'.$token.'" autocomplete="off"><input type="hidden" name="_once" value="'.$token.'">';

        $this->assertSame([], $this->leaks($random));
        foreach (['22000', 'data-minor="22000"', '<input name="amount" value="22000">', '<a href="/x/22000">'] as $leak) {
            $this->assertSame(['22000'], $this->leaks($random.$leak), $leak);
        }
    }

    /** Denetimin kendisi çalışıyor mu: mod kapalıyken aynı sayfalar tutar gösterir. */
    public function test_the_scan_sees_amounts_when_the_mode_is_off(): void
    {
        $this->seedEverything();
        foreach (['/', '/accounts', '/notifications', '/goals'] as $url) {
            $html = (string) $this->actingAs($this->user)->get($url)->assertOk()->getContent();
            $this->assertNotSame([], $this->leaks($html), $url);
        }
    }

    /** "Düzelt" bağlantısıyla açılan form çalışmayı sürdürür; sayfanın geri kalanı gizli kalır. */
    public function test_edit_forms_keep_only_their_own_value(): void
    {
        $this->seedEverything();
        $id = fn (string $model) => $model::where('user_id', $this->user->id)->orderBy('id')->firstOrFail()->getKey();

        foreach ([
            '/accounts' => $id(Account::class), '/budgets' => $id(Budget::class), '/goals' => $id(Goal::class),
            '/recurring' => $id(RecurringRule::class), '/rules' => $id(TransactionRule::class),
        ] as $path => $key) {
            $html = (string) $this->actingAs($this->user)->withCookie('privacy', 'on')->get($path.'?duzenle='.$key)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<input\b[^>]*\svalue="\d+,\d{2}"/u', $html, $path);
            $this->assertSame([], $this->leaks(self::withoutFieldValues($html)), $path);
        }
    }

    public function test_status_message_hides_amounts(): void
    {
        $page = fn () => $this->actingAs($this->user)->withSession(['status' => 'Market için Ocak 2027 bütçesi ₺8.765,43 olarak kuruldu.']);

        $page()->get('/categories')->assertOk()->assertSee('₺8.765,43');
        $page()->withCookie('privacy', 'on')->get('/categories')->assertOk()
            ->assertSee('Market için Ocak 2027 bütçesi ₺••• olarak kuruldu.')->assertDontSee('8.765');
    }

    public function test_sms_preview_hides_amounts_in_the_quoted_text(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka']);
        $sms = 'Hesabinizdan 09.12.2026 tarihinde 1.234,56 TL harcama yapildi. Bakiyeniz 9.876,54 TL.';
        $html = (string) $this->actingAs($this->user)->withCookie('privacy', 'on')->post('/sms/oku', ['text' => $sms])->assertOk()->getContent();

        $this->assertStringContainsString('09.12.2026 tarihinde ••• TL harcama yapildi. Bakiyeniz ••• TL.', $html);
        // Kaydetmek için gereken gizli alanda da metin şifrelidir.
        $this->assertStringNotContainsString('1.234,56', $html);
        $this->assertStringContainsString('name="sms[0][message]" value="gizli:', $html);
    }

    /** Öneri formu kullanıcının açtığı bir kayıt değildir: tutar boş gelir. */
    public function test_recurring_suggestion_does_not_prefill_the_amount(): void
    {
        $account = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank']);
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        foreach (['2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05'] as $date) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '4321.98', 'date' => $date, 'description' => 'Netflix']);
        }
        $open = (string) $this->actingAs($this->user)->get('/recurring')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/\?oneri=([\w-]+)/', $open, $m));

        $this->actingAs($this->user)->get('/recurring?oneri='.$m[1])->assertOk()->assertSee('value="4321,98"', false);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/recurring?oneri='.$m[1])->assertOk()
            ->assertSee(__('recurring.suggestions.filled'))->assertDontSee('4321,98')->assertDontSee('4.321,98');
    }

    #[DataProvider('sentences')]
    public function test_text_masking(string $text, string $expected): void
    {
        $this->assertSame($expected, PrivateText::format($text, true));
        $this->assertSame($text, PrivateText::format($text, false));
    }

    /** @return list<array{string, string}> */
    public static function sentences(): array
    {
        return [
            // Bildirim sınıflarının bugün ve önceki sürümlerde yazdığı cümleler.
            ['Market bütçen 100,00 TRY aşıldı (harcanan 1.100,00 / limit 1.000,00).', 'Market bütçen ••• TRY aşıldı (harcanan ••• / limit •••).'],
            ["Kafe bütçenin %80'ini kullandın; 200,00 TRY kaldı (harcanan 800,00 TRY / limit 1.000,00 TRY, devir dahil).", "Kafe bütçenin %80'ini kullandın; ••• TRY kaldı (harcanan ••• TRY / limit ••• TRY, devir dahil)."],
            ['Geçen ay gelir 1.000,00, gider 500,00, bakiye -500,00 TRY.', 'Geçen ay gelir •••, gider •••, bakiye -••• TRY.'],
            ['3 ödemen yaklaşıyor. İlki: Kira: 1.234.567,89 TRY (tahmini), 25.12.2026 (3 gün sonra)', '3 ödemen yaklaşıyor. İlki: Kira: ••• TRY (tahmini), 25.12.2026 (3 gün sonra)'],
            ['“Market” kategorisinde 5.000,00 TRY; bu kategoride genelde 100,00 TRY civarı harcıyorsun.', '“Market” kategorisinde ••• TRY; bu kategoride genelde ••• TRY civarı harcıyorsun.'],
            ['“Netflix” için her ay yaklaşık 199,99 USD ödüyorsun.', '“Netflix” için her ay yaklaşık ••• USD ödüyorsun.'],
            ['“Araba” hedefine 500,00 TRY ayrıldı.', '“Araba” hedefine ••• TRY ayrıldı.'],
            ['Kasım verisiyle senin sepetinde son 6 ayda enflasyon %45,1, resmî TÜFE %40,2.', 'Kasım verisiyle senin sepetinde son 6 ayda enflasyon %45,1, resmî TÜFE %40,2.'],
            ['Geçen ay gelirin bütçeni karşıladı; tasarruf oranın %21.', 'Geçen ay gelirin bütçeni karşıladı; tasarruf oranın %•••.'],
            // Başka yazımlar: İngilizce, simgeli, kuruşsuz, boşluklu, SMS.
            ['$1,234.56 and ₺499 and 45.1% off', '$••• and ₺••• and 45.1% off'],
            ["1 234,56 / 12\u{A0}345 / 500.000", '••• / ••• / •••'],
            ["TL 45, 45TL'lik, 30 LİRA, €-7", "TL •••, •••TL'lik, ••• LİRA, €-•••"],
            ['200,00 %20 indirimle; 2026-12-22 ve 05/12/26, 1234 ile biten kart, 3/12 taksit', '••• %20 indirimle; 2026-12-22 ve 05/12/26, 1234 ile biten kart, 3/12 taksit'],
        ];
    }

    public function test_unreadable_text_is_hidden_completely(): void
    {
        $this->assertSame('•••', PrivateText::format("bozuk \xff 5,00", true));
    }
}
