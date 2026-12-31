<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Borçtan çıkış planının API'si (ADR 0084): web sayfasıyla aynı sayılar, yetki ve doğrulama. */
class CardPayoffApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setDay('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function setDay(string $time): void
    {
        $this->travelTo($time);
        CarbonImmutable::setTestNow($time);
    }

    /** @param  array<string, mixed>  $overrides */
    private function card(array $overrides = []): Account
    {
        return Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Ana kart', 'type' => 'credit_card', 'currency' => 'TRY',
            'statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => '90000', 'opening_balance' => '-100000', ...$overrides,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function try(array $data): TestResponse
    {
        Sanctum::actingAs($this->user, ['*']);

        return $this->postJson('/api/v1/cards/payoff', $data);
    }

    public function test_one_card_shows_the_end_and_the_restructuring(): void
    {
        $this->card();
        $data = $this->try(['monthly' => '25000'])->assertOk()->json('data');

        $this->assertSame(['TRY', '25000.00', '20000.00', '2027-01'], [$data['currency'], $data['monthly'], $data['least'], $data['first_month']]);
        $this->assertCount(1, $data['plans']);
        $this->assertSame(['rate', '25000.00', $data['plans'][0]['ends_in']], [$data['plans'][0]['order'], $data['plans'][0]['cards'][0]['first_payment'], $data['plans'][0]['cards'][0]['ends_in']]);
        $this->assertGreaterThan(0, $data['plans'][0]['months_saved']);
        $this->assertLessThan((float) $data['minimum']['interest'], (float) $data['plans'][0]['interest']);
        $this->assertSame(['low' => '3.08', 'mid' => '3.58', 'high' => '4.08'], $data['rate_caps']);
        $this->assertSame(['2027-03-17', '2.94', '100000.00', []], [$data['restructuring']['until'], $data['restructuring']['rate'], $data['restructuring']['debt'], $data['restructuring']['cards']]);
        $this->assertSame(['months' => 12, 'installment' => '10545.47', 'fits' => true], array_diff_key($data['restructuring']['terms'][0], ['extra' => 0]));
        $this->assertSame([12, 24, 36, 48], array_column($data['restructuring']['terms'], 'months'));
    }

    public function test_an_amount_below_the_minimum_gives_no_plan(): void
    {
        $this->card();
        $this->try(['monthly' => '7000'])->assertOk()->assertJsonPath('data.plans', [])->assertJsonPath('data.least', '20000.00')
            ->assertJsonPath('data.restructuring.terms.0.fits', false)->assertJsonPath('data.restructuring.terms.1.fits', true);
    }

    public function test_two_cards_known_rates_and_the_deadline(): void
    {
        $first = $this->card(['opening_balance' => '-50000']);
        $second = $this->card(['name' => 'İkinci kart', 'opening_balance' => '-20000']);
        $rates = [['account_id' => $second->id, 'rate' => '1'], ['account_id' => $first->id, 'rate' => '3.5']];
        $data = $this->try(['monthly' => '20000', 'rates' => $rates])->assertOk()->json('data');

        $this->assertSame(['rate', 'small'], array_column($data['plans'], 'order'));
        // Önce yüksek faizli: artan para ilk karta gider; önce küçük borç: ikinci karta.
        $payments = fn (int $i) => array_column($data['plans'][$i]['cards'], 'first_payment', 'id');
        $this->assertSame('4000.00', $payments(0)[$second->id]);
        $this->assertSame('10000.00', $payments(1)[$first->id]);
        $this->assertSame('rate', $data['best']);
        $this->assertSame([$first->id, $second->id], array_column($data['restructuring']['cards'], 'id'));

        $this->setDay('2027-03-18 10:00:00');
        $this->try(['monthly' => '20000'])->assertOk()->assertJsonPath('data.restructuring', null);
    }

    public function test_it_needs_a_card_with_debt_and_a_limit(): void
    {
        $this->try(['monthly' => '1000'])->assertJsonValidationErrorFor('monthly');
        $this->card(['credit_limit' => null]);
        $this->card(['name' => 'Dolar kartı', 'currency' => 'USD']);
        $this->try(['monthly' => '1000'])->assertStatus(422)->assertJsonPath('errors.monthly.0', 'Hesaplanacak kart borcu yok. Limiti girilmiş TL kartlar hesaba girer.');
    }

    public function test_validation_ownership_and_no_writes(): void
    {
        $card = $this->card();
        $other = Account::factory()->create(['type' => 'credit_card', 'currency' => 'TRY']);
        $this->postJson('/api/v1/cards/payoff', ['monthly' => '1000'])->assertUnauthorized();

        foreach (['', '0', '-5', '10.005', '1e3', 'abc'] as $monthly) {
            $this->try(['monthly' => $monthly])->assertStatus(422)->assertJsonValidationErrorFor('monthly');
        }
        $this->try(['monthly' => '1000', 'rates' => [['account_id' => $other->id, 'rate' => '3']]])->assertStatus(422)->assertJsonValidationErrorFor('rates.0.account_id');
        foreach (['10.01', '-1', '3.555'] as $rate) {
            $this->try(['monthly' => '1000', 'rates' => [['account_id' => $card->id, 'rate' => $rate]]])->assertStatus(422)->assertJsonValidationErrorFor('rates.0.rate');
        }
        $this->try(['monthly' => '1000', 'rates' => array_fill(0, 2, ['account_id' => $card->id, 'rate' => '3'])])->assertStatus(422);

        DB::enableQueryLog();
        $this->try(['monthly' => '30000'])->assertOk();
        $writes = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => preg_match('/^(insert|update|delete)/i', $q) === 1);
        $this->assertSame([], array_values($writes));
    }

    public function test_the_plan_is_tracked_replaced_and_dropped(): void
    {
        $this->getJson('/api/v1/cards/payoff-plan')->assertUnauthorized();
        $card = $this->card();
        Sanctum::actingAs($this->user, ['*']);
        $url = '/api/v1/cards/payoff-plan';
        $this->getJson($url)->assertOk()->assertExactJson(['data' => null]);

        $this->putJson($url, ['monthly' => '1000', 'order' => 'rate'])->assertStatus(422)->assertJsonPath('errors.monthly.0', __('cards.payoff.cannotTrack'));
        $this->putJson($url, ['monthly' => '25000'])->assertStatus(422)->assertJsonValidationErrorFor('order');
        $this->putJson($url, ['monthly' => '25000', 'order' => 'x'])->assertStatus(422)->assertJsonValidationErrorFor('order');
        $this->getJson($url)->assertExactJson(['data' => null]);

        $this->putJson($url, ['monthly' => '25000', 'order' => 'rate', 'rates' => [['account_id' => $card->id, 'rate' => '3.5']]])->assertOk()
            ->assertJsonPath('data.status', 'started')->assertJsonPath('data.expected', null);
        $data = $this->getJson($url)->assertOk()->json('data');
        $this->assertSame(['25000.00', 'rate', '100000.00', '0.00', '2027-01'], [$data['monthly'], $data['order'], $data['owed'], $data['behind_by'], $data['next_month']]);
        $this->assertSame([['id' => $card->id, 'name' => 'Ana kart', 'amount' => '25000.00']], $data['next_payments']);
        $this->assertSame($data['planned_end'], $data['current_end']);

        // Ödeme yapılmadan ay döndü: geride.
        $this->setDay('2027-02-02 10:00:00');
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'behind')->assertJsonPath('data.expected', '75000.00')->assertJsonPath('data.behind_by', '25000.00');

        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertExactJson(['data' => null]);
        Sanctum::actingAs($this->user, ['*']);
        $this->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertExactJson(['data' => null]);
    }
}
