<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Models\SavingsCircle;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Circles\SavingsCircles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Gün takibinin API'si (ADR 0093, 0094). */
class SavingsCircleApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/savings-circles';

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        config(['market.enabled' => true]);
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function signIn(?User $user = null): void
    {
        Sanctum::actingAs($user ?? $this->user, ['*']);
    }

    /** @return array<string, mixed> */
    private function body(array $overrides = []): array
    {
        return ['name' => 'Komşular', 'asset' => 'try', 'quantity' => '1000.50', 'rounds' => 5, 'shares' => 1, 'turns' => [3], 'frequency' => 'monthly', 'starts_on' => '2026-10-15', ...$overrides];
    }

    private function circle(array $overrides = []): SavingsCircle
    {
        return app(SavingsCircles::class)->save($this->user->id, ['name' => 'Altın günü', 'asset' => 'quarter', 'quantity' => 10_000, 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => '2026-10-15', ...$overrides], 5, [3]);
    }

    public function test_a_circle_is_added_once_with_its_rounds(): void
    {
        $this->signIn();
        $data = $this->postJson(self::URL, $this->body(), ['Idempotency-Key' => 'gun-1'])->assertCreated()->json('data');
        $this->postJson(self::URL, $this->body(), ['Idempotency-Key' => 'gun-1'])->assertCreated();

        $this->assertDatabaseCount('savings_circles', 1);
        $round = fn (int $number, string $day, string $amount, bool $mine = false) => ['number' => $number, 'due_on' => $day, 'done_on' => null, 'mine' => $mine, 'person' => null, 'amount' => $amount, 'recorded_in' => null];
        $expected = [
            'id' => $data['id'], 'name' => 'Komşular', 'asset' => 'try', 'currency' => 'TRY', 'quantity' => '1000.50', 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => '2026-10-15',
            'finished' => false, 'balance' => '0.00', 'worth' => null, 'worth_date' => null, 'next' => ['number' => 3, 'left' => 5], 'missed' => 2, 'last_target' => null,
            'rounds' => [
                $round(1, '2026-10-15', '1000.50'), $round(2, '2026-11-15', '1000.50'), $round(3, '2026-12-15', '4002.00', true), $round(4, '2027-01-15', '1000.50'), $round(5, '2027-02-15', '1000.50'),
            ],
        ];
        $this->assertSame($expected, $data);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => [$expected]]);
    }

    public function test_marking_writes_the_account_and_undo_takes_it_back(): void
    {
        $this->signIn();
        $url = self::URL.'/'.$this->postJson(self::URL, $this->body())->json('data.id').'/rounds';

        $this->putJson("$url/1/done", ['done' => true, 'done_on' => '2026-10-16', 'target' => (string) $this->bank->id])->assertOk()
            ->assertJsonPath('data.balance', '1000.50')->assertJsonPath('data.last_target', (string) $this->bank->id)
            ->assertJsonPath('data.rounds.0.done_on', '2026-10-16')->assertJsonPath('data.rounds.0.recorded_in', 'account');
        $this->putJson("$url/1/done", ['done' => true, 'target' => (string) $this->bank->id])->assertOk();
        $this->assertSame([100_050], Transfer::where('from_account_id', $this->bank->id)->pluck('amount_minor')->all());

        $this->putJson("$url/3/done", ['done' => true])->assertOk()->assertJsonPath('data.balance', '-3001.50')->assertJsonPath('data.rounds.2.recorded_in', null)->assertJsonPath('data.last_target', null);
        $this->putJson("$url/1/done", ['done' => false])->assertOk()->assertJsonPath('data.rounds.0.done_on', null)->assertJsonPath('data.balance', '-4002.00');
        $this->assertDatabaseCount('transfers', 0);
        $this->putJson("$url/9/done", ['done' => true])->assertNotFound();
    }

    public function test_gold_goes_through_the_account_or_the_portfolio(): void
    {
        DB::table('market_rates')->insert(['symbol' => 'quarter', 'buy' => 80_000_000, 'sell' => 82_000_000, 'change' => 0, 'source' => 'truncgil', 'quoted_at' => now()->utc(), 'fetched_at' => now()->utc()]);
        $url = self::URL.'/'.$this->circle()->id.'/rounds';
        $this->signIn();

        $this->putJson("$url/1/done", ['done' => true, 'target' => (string) $this->bank->id])->assertUnprocessable()->assertJsonValidationErrorFor('paid');
        // API'de tutar noktalı ondalıktır: "8100.50" yerel yazımla okunmaz.
        $this->putJson("$url/1/done", ['done' => true, 'target' => (string) $this->bank->id, 'paid' => '8100.50'])->assertOk()
            ->assertJsonPath('data.balance', '1')->assertJsonPath('data.worth', '8000.00')->assertJsonPath('data.worth_date', null);
        $this->assertSame([810_050], Transfer::pluck('amount_minor')->all());

        $this->putJson("$url/3/done", ['done' => true, 'done_on' => '2026-12-10', 'target' => 'portfolio'])->assertOk()
            ->assertJsonPath('data.balance', '-3')->assertJsonPath('data.worth', '24600.00')->assertJsonPath('data.rounds.2.recorded_in', 'portfolio');
        $this->assertSame([['buy', 40_000]], PortfolioTrade::get()->map(fn (PortfolioTrade $t) => [$t->side, $t->quantity])->all());

        $this->deleteJson(self::URL.'/'.SavingsCircle::firstOrFail()->id)->assertOk();
        $this->assertSame([0, 0, 0], [SavingsCircle::count(), Transfer::count(), PortfolioTrade::count()]);
    }

    public function test_it_is_corrected_and_missed_rounds_are_marked_together(): void
    {
        $circle = $this->circle();
        $url = self::URL.'/'.$circle->id;
        $this->signIn();

        $this->putJson("$url/rounds/4", ['due_on' => '2027-01-20', 'person' => 'Elif'])->assertOk()->assertJsonPath('data.rounds.3.person', 'Elif');
        $this->putJson("$url/rounds/4", ['due_on' => '2027-01-21'])->assertOk()->assertJsonPath('data.rounds.3.person', 'Elif')->assertJsonPath('data.rounds.3.due_on', '2027-01-21');
        $this->putJson("$url/missed")->assertOk()->assertJsonPath('data.missed', 0)->assertJsonPath('data.balance', '2');
        $this->putJson($url, $this->body(['asset' => 'gold', 'quantity' => '2.5']))->assertUnprocessable()->assertJsonValidationErrorFor('asset');
        $this->putJson($url, $this->body(['asset' => 'quarter', 'quantity' => '2', 'rounds' => 6, 'turns' => [6]]))->assertOk()
            ->assertJsonPath('data.quantity', '2')->assertJsonPath('data.rounds.0.amount', '1')->assertJsonPath('data.rounds.3.amount', '2')->assertJsonPath('data.rounds.5.mine', true)->assertJsonCount(6, 'data.rounds');
    }

    public function test_fields_are_checked(): void
    {
        $this->signIn();
        foreach ([
            'quantity' => ['1.000,50', '0', '1000.505', ''], 'rounds' => [1, 61, null], 'shares' => [0, 6, 5], 'turns' => [[6], [1, 2], '3'],
            'turns.0' => [['x']], 'asset' => ['silver'], 'frequency' => ['daily'], 'starts_on' => ['15.10.2026'],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson(self::URL, $this->body([explode('.', $field)[0] => $value]))->assertUnprocessable()->assertJsonValidationErrorFor($field);
            }
        }
        $this->postJson(self::URL, $this->body(['asset' => 'quarter', 'quantity' => '1.5']))->assertJsonValidationErrorFor('quantity');
        $this->assertDatabaseCount('savings_circles', 0);
    }

    public function test_other_users_see_nothing(): void
    {
        $url = self::URL.'/'.$this->circle()->id;
        $this->getJson(self::URL)->assertUnauthorized();
        $this->signIn(User::factory()->create());

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => []]);
        $this->putJson($url, $this->body())->assertNotFound();
        $this->putJson("$url/missed")->assertNotFound();
        $this->putJson("$url/rounds/1", ['due_on' => '2026-10-16'])->assertNotFound();
        $this->putJson("$url/rounds/1/done", ['done' => true])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame([1, 0], [SavingsCircle::count(), DB::table('savings_circle_rounds')->whereNotNull('done_on')->count()]);
    }

    public function test_the_list_reads_prices_once(): void
    {
        DB::table('market_rates')->insert(['symbol' => 'quarter', 'buy' => 80_000_000, 'sell' => 82_000_000, 'change' => 0, 'source' => 'truncgil', 'quoted_at' => now()->utc(), 'fetched_at' => now()->utc()]);
        $this->signIn();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->circle();
        $one = $count();
        $this->circle(['name' => 'İkinci']);
        $this->circle(['name' => 'Üçüncü']);
        $this->assertSame($one, $count());
    }
}
