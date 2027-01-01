<?php

namespace Tests\Feature\Web;

use App\Domain\Rent\RentTax;
use App\Models\StockDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Borsa günleri, halka arz ve vergi rehberi (ADR 0098). */
class StockDaysPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['stocks.enabled' => true]);
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $with */
    private function day(array $with = []): StockDay
    {
        return StockDay::create([...['user_id' => $this->user->id, 'kind' => StockDay::IPO, 'name' => 'Yeni AŞ', 'on_date' => '2027-01-20'], ...$with]);
    }

    public function test_a_day_is_added_listed_and_shown_in_the_calendar(): void
    {
        $this->get('/stocks/gunler')->assertOk()->assertSee('Yaklaşan borsa günün yok.');
        $this->post('/stocks/gunler', ['kind' => 'stock_dividend', 'name' => 'THYAO', 'on_date' => '2027-01-10'])->assertRedirect(route('stocks.days'))->assertSessionHas('status', 'Gün eklendi.');
        $this->day(['name' => 'Geçen AŞ', 'on_date' => '2027-01-09']);
        $this->day(['name' => 'Başkasının', 'user_id' => User::factory()->create()->id]);

        $this->get('/stocks/gunler')->assertOk()->assertSeeInOrder(['Yaklaşanlar', 'THYAO', 'Temettü günü', '10 Ocak 2027', 'Geçenler (1)', 'Geçen AŞ'])->assertDontSee('Başkasının');

        $id = StockDay::where('name', 'THYAO')->value('id');
        $events = fn () => collect($this->getJson('/api/v1/calendar?month=2027-01')->assertOk()->json('data.events'))->all();
        $this->assertSame([['date' => '2027-01-10', 'kind' => 'stock_dividend', 'title' => 'THYAO', 'type' => null, 'amount' => null, 'remaining' => null, 'currency' => 'TRY', 'ref_id' => $id]], $events());
        $this->get('/calendar?ay=2027-01&gun=2027-01-10')->assertOk()->assertSee('Temettü günü')->assertSee(route('stocks.days'), false);

        // Bölüm kapanınca takvimden de düşer, kayıt silinmez.
        config(['stocks.enabled' => false]);
        $this->assertSame([], $events());
        $this->assertDatabaseCount('stock_days', 3);
    }

    public function test_invalid_days_are_refused(): void
    {
        $good = ['kind' => 'stock_ipo', 'name' => 'Yeni AŞ', 'on_date' => '2027-01-20'];
        foreach (['kind' => ['', 'rent_renewal', ['x']], 'name' => ['', str_repeat('a', 61), ['x']], 'on_date' => ['', '2027-01-09', '2029-01-11', '20.01.2027', ['x']]] as $field => $values) {
            foreach ($values as $value) {
                $this->post('/stocks/gunler', [...$good, $field => $value])->assertSessionHasErrors($field);
            }
        }
        $this->assertDatabaseCount('stock_days', 0);

        foreach (range(1, StockDay::MAX_PER_USER) as $i) {
            $this->day(['name' => "Şirket {$i}"]);
        }
        $this->post('/stocks/gunler', $good)->assertSessionHasErrors(['name' => 'En çok 100 gün eklenebilir. Geçenlerden sil.']);
        $this->assertDatabaseCount('stock_days', StockDay::MAX_PER_USER);
    }

    public function test_only_the_owner_deletes_a_day_after_confirming(): void
    {
        $day = $this->day();
        $this->actingAs(User::factory()->create())->delete("/stocks/gunler/{$day->id}", ['_confirmed' => 1])->assertNotFound();
        $this->actingAs($this->user)->delete("/stocks/gunler/{$day->id}")->assertOk();
        $this->assertDatabaseCount('stock_days', 1);
        $this->delete("/stocks/gunler/{$day->id}", ['_confirmed' => 1])->assertRedirect(route('stocks.days'));
        $this->assertDatabaseCount('stock_days', 0);
    }

    public function test_the_guide_shows_the_filing_limits_from_the_tax_table(): void
    {
        // Seri No 332 ve 337 tebliğlerindeki ikinci dilim (GVK 86/1-c).
        $this->assertSame([2026 => 40_000_000, 2027 => 50_000_000], array_combine(RentTax::years(), array_map(RentTax::secondBracket(...), RentTax::years())));
        $this->get('/stocks/rehber')->assertOk()->assertSeeText('2026 yılında alınan temettü için sınır ₺400.000,00;')->assertSeeText('₺800.000,00 tutarına')
            ->assertSeeText('2027 yılında alınan temettü için sınır ₺500.000,00;')->assertSeeText('en çok 30 gün')->assertDontSee('stocks.guide');
    }

    public function test_pages_are_closed_with_the_section_and_to_guests(): void
    {
        $day = $this->day();
        config(['stocks.enabled' => false]);
        $this->get('/stocks/gunler')->assertNotFound();
        $this->get('/stocks/rehber')->assertNotFound();
        $this->post('/stocks/gunler', ['kind' => 'stock_ipo', 'name' => 'A', 'on_date' => '2027-01-20'])->assertNotFound();
        $this->delete("/stocks/gunler/{$day->id}", ['_confirmed' => 1])->assertNotFound();
        config(['stocks.enabled' => true]);
        auth()->logout();
        $this->get('/stocks/gunler')->assertRedirect(route('login'));
    }
}
