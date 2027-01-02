<?php

namespace Tests\Feature\Web;

use App\Models\SalaryEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Maaş ve vergi dilimi sayfası (ADR 0100). Hesabın resmî örnekleri PayrollTest'tedir. */
class SalaryPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-06-10 10:00:00');
        $this->user = User::factory()->create(['locale' => 'tr']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        $this->travelTo($time);
        CarbonImmutable::setTestNow($time);
    }

    private function save(array $data): void
    {
        $this->post('/salary', $data)->assertSessionHasNoErrors()->assertRedirect('/salary');
    }

    public function test_salary_raise_and_bonus_become_the_months_of_the_year(): void
    {
        $this->get('/salary')->assertOk()->assertSee('Brüt maaşını ekle');
        $this->save(['kind' => 'salary', 'month' => '2027-01', 'gross' => '100.000']);
        $this->save(['kind' => 'salary', 'month' => '2027-07', 'gross' => '120.000,50', 'new_job' => '1']);
        $this->save(['kind' => 'extra', 'month' => '2027-03', 'gross' => '50000', 'new_job' => '1']);

        $months = SalaryEntry::monthsOf(SalaryEntry::of($this->user->id), 2027);
        $this->assertSame([10_000_000, 10_000_000, 15_000_000, 10_000_000, 10_000_000, 10_000_000, 12_000_050], array_slice(array_column($months, 'gross'), 0, 7));
        // İş değişikliği yalnızca maaş kaydında tutulur.
        $this->assertSame([7], array_keys(array_filter($months, fn (array $m) => $m['new_job'])));

        // Ocak: 100.000 - 15.000 prim - (12.750 - 5.478,17) vergi - 432,89 damga.
        $this->get('/salary')->assertOk()->assertSee('₺77.295,28')->assertSee('%15')->assertSee('%20')->assertSee('(üst dilime geçtin)')->assertSee('beyanname');
    }

    public function test_the_same_month_replaces_and_zero_stops_the_salary(): void
    {
        $this->save(['kind' => 'salary', 'month' => '2027-01', 'gross' => '60000']);
        $this->save(['kind' => 'salary', 'month' => '2027-01', 'gross' => '70000']);
        $this->save(['kind' => 'salary', 'month' => '2027-04', 'gross' => '0']);
        $this->assertDatabaseCount('salary_entries', 2);
        $this->assertSame([1, 2, 3], array_keys(SalaryEntry::monthsOf(SalaryEntry::of($this->user->id), 2027)));
        $this->get('/salary')->assertOk()->assertSee('Maaş yok')->assertSee('₺70.000,00')->assertDontSee('₺60.000,00');
    }

    public function test_last_years_salary_continues_and_an_unknown_year_says_so(): void
    {
        SalaryEntry::create(['user_id' => $this->user->id, 'month' => '2026-09-01', 'kind' => 'salary', 'gross_minor' => 5_000_000, 'new_job' => true]);
        $months = SalaryEntry::monthsOf(SalaryEntry::of($this->user->id), 2027);
        $this->assertCount(12, $months);
        $this->assertSame(['gross' => 5_000_000, 'new_job' => false], $months[1]);

        $this->at('2028-01-05 10:00:00');
        $this->get('/salary')->assertOk()->assertSee('2028 yılının asgari ücreti')->assertDontSee('name="gross"', false);
        $this->post('/salary', ['kind' => 'salary', 'month' => '2028-01', 'gross' => '60000'])->assertSessionHasErrors('month');
    }

    public function test_validation(): void
    {
        foreach ([
            ['month', ['month' => '2026-12']], ['month', ['month' => '2027-13']], ['month', ['month' => ['2027-01']]], ['kind', ['kind' => 'x']],
            ['gross', ['gross' => '']], ['gross', ['gross' => '-5']], ['gross', ['gross' => 'abc']], ['gross', ['kind' => 'extra', 'gross' => '0']],
        ] as [$field, $change]) {
            $this->post('/salary', [...['kind' => 'salary', 'month' => '2027-01', 'gross' => '60000'], ...$change])->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('salary_entries', 0);
    }

    public function test_entries_belong_to_their_owner_and_hide_with_privacy(): void
    {
        $this->save(['kind' => 'salary', 'month' => '2027-01', 'gross' => '60000']);
        $entry = SalaryEntry::sole();
        $this->withCookie('privacy', 'on')->get('/salary')->assertOk()->assertSee('₺•••')->assertDontSee('60.000')->assertDontSee('<td class="py-2 pl-2 text-right text-ink-2">%', false)->assertDontSee('(üst dilime geçtin)');

        $this->actingAs(User::factory()->create());
        $this->get('/salary')->assertOk()->assertDontSee('60.000')->assertDontSee('60,000');
        $this->delete('/salary/'.$entry->id)->assertNotFound();
        $this->actingAs($this->user);
        $this->delete('/salary/'.$entry->id)->assertRedirect('/salary');
        $this->assertDatabaseCount('salary_entries', 0);
    }

    public function test_the_page_speaks_english(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->save(['kind' => 'salary', 'month' => '2027-01', 'gross' => '100,000']);
        $this->get('/salary')->assertOk()->assertSee('Net this month')->assertSee('77,295.28')->assertSee('15%');
    }
}
