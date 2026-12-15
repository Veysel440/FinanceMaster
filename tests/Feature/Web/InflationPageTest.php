<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Services\Inflation\CpiRates;
use App\Services\Insights\IncomeThreshold;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Enflasyon sayfası: gelir eşiği, sepet seçimi, bütçe önerisi uygulama, yetki. */
class InflationPageTest extends TestCase
{
    use RefreshDatabase;

    private const MONTHS = ['2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'];

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, float>  $groups */
    private function rates(array $groups): void
    {
        $rows = [];
        foreach ($groups as $group => $rate) {
            foreach (self::MONTHS as $m) {
                $rows[] = ['group' => $group, 'period' => $m, 'monthly_change' => $rate];
            }
        }
        app(CpiRates::class)->store($rows, 'csv');
    }

    private function category(string $name, ?User $owner = null): Category
    {
        return Category::factory()->create(['user_id' => ($owner ?? $this->user)->id, 'name' => $name]);
    }

    private function spend(Category $category, int $minor, string $date, string $type = 'expense'): void
    {
        DB::table('transactions')->insert([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id,
            'type' => $type, 'amount_minor' => $minor, 'currency' => 'TRY', 'date' => $date,
            'description' => $category->name, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0: Category, 1: Category} */
    private function basket(): array
    {
        $this->rates(['general' => 2.0, 'food' => 3.0, 'housing' => 1.0]);
        $market = $this->category('Market');
        $rent = $this->category('Kira');
        $salary = $this->category('Maaş');
        foreach (self::MONTHS as $i => $m) {
            $this->spend($market, 60000, $m.'-10');
            $this->spend($rent, 40000, $m.'-01');
            $this->spend($salary, $i < 6 ? 2000000 : 2100000, $m.'-05', 'income');
        }

        return [$market, $rent];
    }

    // --- Algoritma ---

    public function test_income_threshold_uses_integer_money(): void
    {
        $months = array_map(fn ($v) => ['income_minor' => $v], [1000000, 1000000, 1000001, 0, 0, 1100000, 1100000, 1100000]);
        // Taban 1.000.000 (aşağı), %12,34 → 1.123.400; güncel 1.100.000 → 23.400 altında.
        $this->assertSame(['base' => 1000000, 'needed' => 1123400, 'current' => 1100000, 'gap' => -23400], IncomeThreshold::compute($months, 12.34));
        // Yarım yukarı: 3 × 1,005 = 3,015 → 3 (0,5 altı) ; 101 × 1,005 = 101,505 → 102.
        $this->assertSame(102, IncomeThreshold::compute(array_fill(0, 6, ['income_minor' => 101]), 0.5)['needed']);
        $this->assertNull(IncomeThreshold::compute(array_fill(0, 5, ['income_minor' => 100]), 1.0));
        $this->assertNull(IncomeThreshold::compute([...array_fill(0, 3, ['income_minor' => 0]), ...array_fill(0, 3, ['income_minor' => 100])], 1.0));
    }

    // --- Sayfa ---

    public function test_no_cpi_data_shows_empty_state(): void
    {
        $this->actingAs($this->user)->get('/inflation')->assertOk()->assertSee(__('inflation.noData.title'));
    }

    public function test_page_shows_personal_rate_basket_and_threshold(): void
    {
        $this->basket();

        $this->actingAs($this->user)->get('/inflation')->assertOk()
            ->assertSee(__('inflation.headline.personal'))
            ->assertSee(__('inflation.groups.food'))
            ->assertSee('Market')
            ->assertSee(__('web.inflation.threshold'))
            ->assertSee(__('web.inflation.driver', ['group' => __('inflation.groups.food'), 'points' => __('inflation.basket.points', ['value' => '25,5'])]));
    }

    public function test_choosing_a_group_saves_only_for_this_user(): void
    {
        [$market] = $this->basket();

        $this->actingAs($this->user)->put('/inflation/kategori/'.$market->id, ['cpi_group' => 'restaurants'])
            ->assertRedirect(route('inflation.index').'#sepet');
        $this->assertDatabaseHas('category_cpi_groups', ['user_id' => $this->user->id, 'category_id' => $market->id, 'cpi_group' => 'restaurants']);

        // Boş seçim kaydı siler (addan tahmine döner).
        $this->actingAs($this->user)->put('/inflation/kategori/'.$market->id, ['cpi_group' => '']);
        $this->assertDatabaseMissing('category_cpi_groups', ['category_id' => $market->id]);

        $this->actingAs($this->user)->put('/inflation/kategori/'.$market->id, ['cpi_group' => 'rockets'])->assertSessionHasErrors('cpi_group');

        $other = User::factory()->create();
        $theirs = $this->category('Onların', $other);
        $this->actingAs($this->user)->put('/inflation/kategori/'.$theirs->id, ['cpi_group' => 'food'])->assertNotFound();
        $this->assertDatabaseCount('category_cpi_groups', 0);
    }

    public function test_budget_suggestion_is_recomputed_on_the_server(): void
    {
        [$market] = $this->basket();
        Budget::create(['user_id' => $this->user->id, 'category_id' => $market->id, 'amount' => '1000', 'month' => '2026-12-01']);

        $page = $this->actingAs($this->user)->get('/inflation')->assertOk()->getContent();
        $this->assertStringContainsString(route('inflation.budgets.apply', $market->id), $page);

        // İstemcinin gönderdiği tutar yok sayılır.
        $this->actingAs($this->user)->post('/inflation/butce/'.$market->id, ['amount' => '1'])->assertRedirect(route('inflation.index').'#butce');
        $created = Budget::where('user_id', $this->user->id)->whereDate('month', '2027-01-01')->sole();
        $this->assertSame($market->id, $created->category_id);
        // Gıda aylık %3: 1.000 → 1.030 (yuvarlama birimine yukarı).
        $this->assertGreaterThan(100000, $created->amount->minor);
        $this->assertLessThanOrEqual(110000, $created->amount->minor);

        // İkinci kez: öneri artık yok (gelecek ay planlı) → hata, yeni kayıt yok.
        $this->actingAs($this->user)->post('/inflation/butce/'.$market->id)->assertSessionHasErrors('budget');
        $this->assertSame(1, Budget::where('user_id', $this->user->id)->whereDate('month', '2027-01-01')->count());
    }

    public function test_cannot_apply_a_suggestion_for_someone_elses_category(): void
    {
        $this->basket();
        $other = User::factory()->create(['currency' => 'TRY']);
        $theirs = $this->category('Onların', $other);
        Budget::create(['user_id' => $other->id, 'category_id' => $theirs->id, 'amount' => '1000', 'month' => '2026-12-01']);

        $this->actingAs($this->user)->post('/inflation/butce/'.$theirs->id)->assertSessionHasErrors('budget');
        $this->assertSame(0, Budget::whereDate('month', '2027-01-01')->count());
    }

    public function test_privacy_mode_hides_amounts(): void
    {
        [$market] = $this->basket();
        Budget::create(['user_id' => $this->user->id, 'category_id' => $market->id, 'amount' => '1234.56', 'month' => '2026-12-01']);

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/inflation')->assertOk()->getContent();
        foreach (['1.234,56', '7.200,00', '21.000,00', '20.000,00'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $this->rates(['general' => 2.0]);
        $evil = $this->category('<script>alert(1)</script>');
        foreach (self::MONTHS as $m) {
            $this->spend($evil, 1000, $m.'-10');
        }

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->actingAs($this->user)->get('/inflation')->assertOk()->getContent());
    }

    public function test_query_count_does_not_grow_with_categories(): void
    {
        // Taban durumda da bir bütçe var: öneri sorgusu bütçe varken çalışır.
        [$market] = $this->basket();
        Budget::create(['user_id' => $this->user->id, 'category_id' => $market->id, 'amount' => '100', 'month' => '2026-12-01']);
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/inflation')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // İlk çağrı TÜFE bağlamını önbelleğe yazar; ölçüm ısınmış önbellekle.
        $count();
        $few = $count();
        foreach (['Kafe', 'Otobüs', 'Eczane', 'Sinema', 'Kitap'] as $name) {
            $c = $this->category($name);
            foreach (self::MONTHS as $m) {
                $this->spend($c, 5000, $m.'-15');
            }
            Budget::create(['user_id' => $this->user->id, 'category_id' => $c->id, 'amount' => '100', 'month' => '2026-12-01']);
        }

        $this->assertSame($few, $count());
    }
}
