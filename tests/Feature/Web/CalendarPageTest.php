<?php

namespace Tests\Feature\Web;

use App\Actions\Transfers\CreateTransfer;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\View\CalendarGrid;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Takvim: ızgara, özet, en yoğun hafta, gün ayrıntısı, yetki. */
class CalendarPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '0']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
    }

    private function rule(string $description, string $amount, string $start, string $type = 'expense', ?User $owner = null): void
    {
        $owner ??= $this->user;
        RecurringRule::create([
            'user_id' => $owner->id, 'account_id' => $owner->is($this->user) ? $this->bank->id : Account::factory()->create(['user_id' => $owner->id])->id,
            'category_id' => $this->rent->id, 'type' => $type, 'amount' => $amount, 'description' => $description,
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start,
        ]);
    }

    private function spend(string $amount, string $date, string $type = 'expense'): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->rent->id,
            'type' => $type, 'amount' => $amount, 'date' => $date, 'description' => 'Kayıt',
        ]);
    }

    // --- Izgara ---

    public function test_grid_starts_on_monday_and_finds_busiest_week(): void
    {
        $today = CarbonImmutable::parse('2026-12-10');
        $data = ['month' => '2026-12', 'days' => [['date' => '2026-12-03', 'currency' => 'TRY', 'income_minor' => 500, 'expense_minor' => 200]], 'events' => [
            ['date' => '2026-12-15', 'kind' => 'recurring', 'type' => 'expense', 'amount_minor' => 1000, 'currency' => 'TRY', 'title' => 'a', 'ref_id' => 1, 'planned' => true],
            ['date' => '2026-12-22', 'kind' => 'installment', 'type' => 'expense', 'amount_minor' => 700, 'currency' => 'TRY', 'title' => 'b', 'ref_id' => 2, 'planned' => true],
            ['date' => '2026-12-24', 'kind' => 'recurring', 'type' => 'expense', 'amount_minor' => 700, 'currency' => 'TRY', 'title' => 'c', 'ref_id' => 3, 'planned' => true],
            // Geçmiş plan, kart son ödemesi, hedef ve başka birim yoğunluğa girmez.
            ['date' => '2026-12-02', 'kind' => 'recurring', 'type' => 'expense', 'amount_minor' => 99999, 'currency' => 'TRY', 'title' => 'd', 'ref_id' => 4, 'planned' => true],
            ['date' => '2026-12-16', 'kind' => 'card_due', 'type' => 'expense', 'amount_minor' => 99999, 'currency' => 'TRY', 'title' => 'e', 'ref_id' => 5, 'planned' => true],
            ['date' => '2026-12-17', 'kind' => 'goal_deadline', 'type' => null, 'amount_minor' => 99999, 'currency' => 'TRY', 'title' => 'f', 'ref_id' => 6, 'planned' => false],
            ['date' => '2026-12-18', 'kind' => 'recurring', 'type' => 'expense', 'amount_minor' => 99999, 'currency' => 'USD', 'title' => 'g', 'ref_id' => 7, 'planned' => true],
            ['date' => '2026-12-30', 'kind' => 'recurring', 'type' => 'income', 'amount_minor' => 5000, 'currency' => 'TRY', 'title' => 'h', 'ref_id' => 8, 'planned' => true],
        ]];

        $g = CalendarGrid::build($data, $today, 'TRY');

        // 1 Aralık 2026 Salı: ilk hafta Pazartesi boş, 5 hafta.
        $this->assertCount(5, $g['weeks']);
        $this->assertNull($g['weeks'][0][0]);
        $this->assertSame('2026-12-01', $g['weeks'][0][1]['date']->toDateString());
        // 15'i hafta 2 (1000), 22+24 hafta 3 (1400) → en yoğun hafta 3.
        $this->assertSame([0, 0, 1000, 1400, 0], $g['weekLoads']);
        $this->assertSame(3, $g['busiestWeek']);
        $this->assertSame(['income' => 500, 'expense' => 200, 'plannedIncome' => 5000, 'plannedExpense' => 2400], $g['summary']['TRY']);
        $this->assertSame(99999, $g['summary']['USD']['plannedExpense']);
    }

    // --- Sayfa ---

    public function test_page_shows_month_and_selected_day(): void
    {
        $this->rule('Ev kirası', '12500', '2026-12-15');
        $this->spend('250', '2026-12-03');

        $this->actingAs($this->user)->get('/calendar?gun=2026-12-15')->assertOk()
            ->assertSee('Aralık 2026')
            ->assertSee('aria-current="date"', false)
            ->assertSee('Ev kirası')
            ->assertSee('₺12.500,00')
            ->assertSee(__('web.calendar.busiest'));
    }

    public function test_card_due_day_shows_what_is_left_of_the_statement(): void
    {
        // 5 Aralık'ta kesilen ekstrenin son ödeme günü 15 Aralık.
        $card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card', 'opening_balance' => '0',
            'statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $card->id, 'category_id' => $this->rent->id,
            'type' => 'expense', 'amount' => '1000', 'date' => '2026-12-01', 'description' => 'Kayıt',
        ]);
        $pay = fn (string $amount) => app(CreateTransfer::class)->handle($this->user->id, ['from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'amount' => $amount, 'date' => '2026-12-08']);
        // Yalnızca gün ayrıntısı: harcamanın kendisi ay özetinde ve 1 Aralık hücresinde de yazar.
        $day = fn () => Str::after($this->actingAs($this->user)->get('/calendar?gun=2026-12-15')->assertOk()->getContent(), 'id="gun"');

        $this->assertStringContainsString('₺1.000,00', $day());
        $this->assertStringNotContainsString(__('calendar.day.cardPaid'), $day());

        $pay('400');
        $this->assertStringContainsString('₺600,00', $day());
        $this->assertStringNotContainsString('₺1.000,00', $day());

        $pay('600');
        $this->assertStringContainsString(__('calendar.day.cardPaid'), $day());
        $this->assertStringNotContainsString('₺1.000,00', $day());
        // API sözleşmesi değişmez: tutar ekstrenin tamamıdır.
        $events = collect($this->getJson('/api/v1/calendar?month=2026-12')->assertOk()->json('data.events'));
        $this->assertSame('1000.00', $events->firstWhere('kind', 'card_due')['amount']);
    }

    public function test_bad_month_or_day_falls_back(): void
    {
        foreach (['2026-13', '1999-01', '2040-01', 'x', '2026-1'] as $bad) {
            $this->actingAs($this->user)->get('/calendar?ay='.$bad)->assertOk()->assertSee('Aralık 2026');
        }
        // Ay dışındaki gün ve olmayan gün seçilmez.
        $this->actingAs($this->user)->get('/calendar?ay=2027-02&gun=2027-02-30')->assertOk()->assertDontSee('aria-current="date"', false);
        $this->actingAs($this->user)->get('/calendar?ay=2027-02&gun=2027-03-01')->assertOk()->assertDontSee('aria-current="date"', false);
        $this->actingAs($this->user)->get('/calendar?ay=2027-02')->assertOk()->assertSee('Şubat 2027');
    }

    public function test_someone_elses_data_is_invisible(): void
    {
        $other = User::factory()->create(['currency' => 'TRY']);
        $this->rule('Onların kirası', '999', '2026-12-15', 'expense', $other);

        $this->actingAs($this->user)->get('/calendar?gun=2026-12-15')->assertOk()->assertDontSee('Onların kirası');
    }

    public function test_privacy_mode_hides_amounts(): void
    {
        $this->rule('Kira', '4321.98', '2026-12-15');
        $this->spend('1234.56', '2026-12-03');

        foreach (['/calendar', '/calendar?gun=2026-12-15', '/calendar?gun=2026-12-03'] as $url) {
            $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('4.321,98', $html, $url);
            $this->assertStringNotContainsString('1.234,56', $html, $url);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $this->rule('<script>alert(1)</script>', '10', '2026-12-15');

        $html = $this->actingAs($this->user)->get('/calendar?gun=2026-12-15')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_query_count_does_not_grow_with_rules(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/calendar')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->rule('Kural', '10', '2026-12-20');
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->rule('Kural '.$i, '10', '2026-12-2'.$i);
        }

        $this->assertSame($few, $count());
    }

    public function test_lease_return_and_warranty_days_are_shown_without_an_amount(): void
    {
        $this->rule('Ev kirası', '20000', '2027-01-05');
        $rent = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => RecurringRule::value('id'), 'started_on' => '2024-02-29']);
        $phone = Warranty::create(['user_id' => $this->user->id, 'name' => 'Telefon', 'online' => true, 'delivered_on' => '2026-12-06', 'warranty_months' => 24]);
        // Bugünden önce geçen gün ve başkasının ürünü görünmez.
        Warranty::create(['user_id' => $this->user->id, 'name' => 'Eski', 'online' => true, 'delivered_on' => '2026-11-20', 'warranty_months' => 0]);
        Warranty::create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının', 'online' => true, 'delivered_on' => '2026-12-06', 'warranty_months' => 24]);

        $events = fn (string $month) => collect($this->actingAs($this->user)->getJson('/api/v1/calendar?month='.$month)->assertOk()->json('data.events'))->where('kind', '!=', 'recurring')->values()->all();
        $event = fn (string $date, string $kind, string $title, int $id) => ['date' => $date, 'kind' => $kind, 'title' => $title, 'type' => null, 'amount' => null, 'remaining' => null, 'currency' => 'TRY', 'ref_id' => $id];
        $this->assertSame([$event('2026-12-20', 'return_by', 'Telefon', $phone->id)], $events('2026-12'));
        $this->assertSame([$event('2028-12-06', 'warranty_end', 'Telefon', $phone->id)], $events('2028-12'));
        // 29 Şubat'ta başlayan sözleşme artık olmayan yılda 28 Şubat'ta yenilenir.
        $this->assertSame([$event('2027-02-28', 'rent_renewal', 'Ev kirası', $rent->id)], $events('2027-02'));

        $this->get('/calendar?ay=2026-12&gun=2026-12-20')->assertOk()->assertSee('İade için son gün')->assertSee(route('warranties.index'), false);
        $this->get('/calendar?ay=2027-02&gun=2027-02-28')->assertOk()->assertSee('#kira-'.$rent->id, false);
    }

    public function test_vehicle_days_are_shown_without_an_amount(): void
    {
        // 31 Ocak 2027 pazardır: MTV 1 Şubat'ta biter.
        $car = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Araba', 'mtv' => true, 'mtv_minor' => 285000, 'casco_on' => '2027-02-10']);
        Vehicle::create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının', 'mtv' => true]);

        $events = fn (string $month) => array_map(fn (array $e) => [$e['date'], $e['kind'], $e['title'], $e['amount'], $e['ref_id']], $this->actingAs($this->user)->getJson('/api/v1/calendar?month='.$month)->assertOk()->json('data.events'));
        $this->assertSame([], $events('2027-01'));
        $this->assertSame([['2027-02-01', 'vehicle_tax', 'Araba', null, $car->id], ['2027-02-10', 'casco_end', 'Araba', null, $car->id]], $events('2027-02'));

        $this->get('/calendar?ay=2027-02&gun=2027-02-01')->assertOk()->assertSeeText('MTV taksiti için son gün')->assertSee('#arac-'.$car->id, false)
            // Açıklamada yalnızca bu ayın türleri yazar.
            ->assertSeeText('Kaskonun son günü')->assertDontSeeText('Egzoz ölçümü için son gün');
    }
}
