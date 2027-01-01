<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Kira beyanı hazırlığının API'si (ADR 0091, 0092). Hesabın kendisi RentTaxTest ve RentTaxPageTest'tedir. */
class RentTaxApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/rent-tax';

    private User $user;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2027-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira geliri']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    private function signIn(): void
    {
        Sanctum::actingAs($this->user, ['*']);
    }

    private function home(?User $user = null): RentalHome
    {
        $home = RentalHome::create(['user_id' => ($user ?? $this->user)->id, 'name' => 'Daire', 'share_part' => 1, 'share_whole' => 1]);
        $home->setTotal(2026, 360_000_00);

        return $home;
    }

    private function payment(array $overrides = []): Transaction
    {
        $account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);

        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id, 'type' => 'expense', 'currency' => 'TRY', 'amount' => '1000.00', 'date' => '2026-05-01', ...$overrides]);
    }

    /** @return array<string, mixed> */
    private function expense(int $home, array $overrides = []): array
    {
        return ['year' => 2026, 'home' => $home, 'kind' => 'repair', 'spent_on' => '2026-05-01', 'amount' => '120000.00', ...$overrides];
    }

    public function test_a_home_its_rent_answers_and_expenses_become_an_estimate(): void
    {
        $this->signIn();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.year', 2026)->assertJsonPath('data.years', [2027, 2026])->assertJsonPath('data.open', false)
            ->assertJsonPath('data.status', 'empty')->assertJsonPath('data.homes', [])->assertJsonPath('data.answers', null)->assertJsonPath('data.lump', null);

        $body = ['name' => 'Daire', 'source' => 'category:'.$this->category->id, 'share_part' => 1, 'share_whole' => 2];
        $id = $this->postJson(self::URL.'/homes', $body, ['Idempotency-Key' => 'ev-1'])->assertCreated()->json('data.id');
        $this->postJson(self::URL.'/homes', $body, ['Idempotency-Key' => 'ev-1'])->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('rental_homes', 1);
        $this->payment(['type' => 'income', 'amount' => '30000.00']);
        $home = ['id' => $id, 'name' => 'Daire', 'source' => 'category:'.$this->category->id, 'share_part' => 1, 'share_whole' => 2, 'mine' => '15000.00', 'recorded' => '30000.00', 'count' => 1, 'typed' => null, 'foreign' => false];
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.homes', [$home])->assertJsonPath('data.status', 'ask');

        $this->putJson(self::URL."/homes/$id", ['name' => 'Kadıköy', 'source' => null, 'share_part' => 1, 'share_whole' => 1])->assertOk();
        $this->putJson(self::URL."/homes/$id/total", ['year' => 2026, 'total' => '360000.00'])->assertOk();
        $this->putJson(self::URL.'/answers', ['year' => 2026, 'business' => false, 'over_limit' => false, 'other_income' => false])->assertOk();

        // 360.000 − 58.000 = 302.000; götürü 45.300; matrah 256.700; vergi 28.500 + 66.700 × %20 = 41.840.
        $data = $this->getJson(self::URL.'?year=2026')->assertOk()->json('data');
        $lump = ['exemption' => '58000.00', 'expense' => '45300.00', 'base' => '256700.00', 'tax' => '41840.00', 'first' => '20920.00', 'second' => '20920.00', 'stamp' => '1520.50'];
        $this->assertSame($lump, $data['lump']);
        $this->assertSame([2026, 'due', '360000.00', '58000.00', '1500000.00', true, 15, '54000.00', null, [], '0.00'], [$data['year'], $data['status'], $data['gross'], $data['exemption'], $data['income_limit'], $data['exempt'], $data['lump_percent'], $data['real_threshold'], $data['real'], $data['expenses'], $data['expenses_total']]);
        $this->assertSame(['business' => false, 'over_limit' => false, 'other_income' => false], $data['answers']);
        $this->assertSame(['Kadıköy', null, '360000.00', '360000.00'], [$data['homes'][0]['name'], $data['homes'][0]['source'], $data['homes'][0]['typed'], $data['homes'][0]['mine']]);

        // 120.000 × 302.000 ÷ 360.000 = 100.666,67.
        $row = $this->expense($id, ['note' => 'Çatı']);
        $expense = $this->postJson(self::URL.'/expenses', $row, ['Idempotency-Key' => 'gider-1'])->assertCreated()->json('data.id');
        $this->postJson(self::URL.'/expenses', $row, ['Idempotency-Key' => 'gider-1'])->assertCreated();
        $data = $this->getJson(self::URL)->assertOk()->assertJsonPath('data.real.expense', '100666.67')->assertJsonPath('data.expenses_total', '120000.00')->json('data');
        $this->assertSame([['id' => $expense, 'home_id' => $id, 'home' => 'Kadıköy', 'kind' => 'repair', 'spent_on' => '2026-05-01', 'amount' => '120000.00', 'note' => 'Çatı', 'transaction_id' => null]], $data['expenses']);

        $this->deleteJson(self::URL."/expenses/$expense")->assertOk();
        $this->putJson(self::URL."/homes/$id/total", ['year' => 2026, 'total' => null])->assertOk();
        $this->getJson(self::URL)->assertJsonPath('data.status', 'empty')->assertJsonPath('data.homes.0.typed', null);
        $this->deleteJson(self::URL."/homes/$id")->assertOk();
        $this->assertDatabaseCount('rental_homes', 0);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_an_expense_from_a_transaction_cannot_exceed_it(): void
    {
        $home = $this->home();
        $payment = $this->payment();
        $this->signIn();

        $this->postJson(self::URL.'/expenses', $this->expense($home->id, ['amount' => '600.00', 'transaction_id' => $payment->id]))->assertCreated();
        $this->postJson(self::URL.'/expenses', $this->expense($home->id, ['amount' => '400.01', 'transaction_id' => $payment->id]))->assertJsonValidationErrorFor('transaction_id');
        $this->getJson(self::URL)->assertJsonPath('data.expenses.0.transaction_id', $payment->id);
    }

    public function test_sources_put_rent_first_and_stay_private(): void
    {
        $account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $rule = RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id, 'type' => 'income', 'description' => 'Daire kirası', 'amount' => '30000.00', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-02-01']);
        $theirs = Category::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının kirası']);
        $this->signIn();

        $data = $this->getJson(self::URL.'/sources')->assertOk()->json('data');
        $this->assertSame(['source' => 'rule:'.$rule->id, 'kind' => 'rule', 'name' => 'Daire kirası'], $data[0]);
        $this->assertSame(['source' => 'category:'.$this->category->id, 'kind' => 'category', 'name' => 'Kira geliri'], $data[1]);
        $this->assertNotContains('category:'.$theirs->id, array_column($data, 'source'));
    }

    public function test_the_year_is_limited_and_follows_the_filing_season(): void
    {
        $this->signIn();
        foreach (['2025', '2028', 'x'] as $year) {
            $this->getJson(self::URL.'?year='.$year)->assertUnprocessable()->assertJsonValidationErrorFor('year');
        }
        $this->getJson(self::URL.'?year=2027')->assertOk()->assertJsonPath('data.open', true);
        $this->at('2027-04-01');
        $this->getJson(self::URL)->assertJsonPath('data.year', 2027);
        // Tutarları bilinmeyen yılda vergi uydurulmaz.
        $this->at('2028-05-01');
        $this->getJson(self::URL)->assertJsonPath('data.year', 2028)->assertJsonPath('data.exemption', null)->assertJsonPath('data.income_limit', null)->assertJsonPath('data.lump', null);
    }

    public function test_validation_and_ownership(): void
    {
        foreach (['', '/sources'] as $path) {
            $this->getJson(self::URL.$path)->assertUnauthorized();
        }
        $theirs = $this->home(User::factory()->create());
        $expense = RentalHomeExpense::create(['user_id' => $theirs->user_id, 'rental_home_id' => $theirs->id, 'kind' => 'repair', 'spent_on' => '2026-06-01', 'amount_minor' => 100]);
        $mine = $this->home();
        $this->signIn();

        $this->assertSame([$mine->id], array_column($this->getJson(self::URL)->json('data.homes'), 'id'));
        $body = ['name' => 'Ev', 'source' => null, 'share_part' => 1, 'share_whole' => 1];
        $this->putJson(self::URL.'/homes/'.$theirs->id, $body)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->putJson(self::URL.'/homes/'.$theirs->id.'/total', ['year' => 2026, 'total' => null])->assertNotFound();
        $this->deleteJson(self::URL.'/homes/'.$theirs->id)->assertNotFound();
        $this->deleteJson(self::URL.'/expenses/'.$expense->id)->assertNotFound();
        $this->postJson(self::URL.'/expenses', $this->expense($theirs->id))->assertJsonValidationErrorFor('home');

        foreach (['name' => '', 'source' => 'rule:999999', 'share_part' => 2] as $field => $bad) {
            $this->postJson(self::URL.'/homes', [...$body, $field => $bad])->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }
        // Yerel yazım ("1.234,56") yalnızca web formunda çevrilir.
        foreach (['amount' => '1.234,56', 'kind' => 'interest', 'spent_on' => '2027-01-01', 'year' => 2025] as $field => $bad) {
            $this->postJson(self::URL.'/expenses', $this->expense($mine->id, [$field => $bad]))->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }
        $this->putJson(self::URL.'/homes/'.$mine->id.'/total', ['year' => 2026, 'total' => '1.234,56'])->assertJsonValidationErrorFor('total');
        $this->putJson(self::URL.'/answers', ['year' => 2026, 'business' => null])->assertJsonValidationErrors(['business', 'over_limit', 'other_income']);
        $this->assertSame([1, 2], [RentalHomeExpense::count(), RentalHome::count()]);
    }
}
