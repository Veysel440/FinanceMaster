<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\User;
use App\Services\Inflation\CpiRates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Unit\Rent\RentCapTest;

/** Kira artışının API'si (ADR 0085, 0088): web sayfasıyla aynı sayılar, onay, yetki ve doğrulama. */
class RentApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/rents';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $rows = [];
        foreach (RentCapTest::monthly() as $month => $change) {
            $rows[] = ['group' => 'general', 'period' => $month, 'monthly_change' => $change];
        }
        app(CpiRates::class)->store($rows, 'csv');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $overrides */
    private function rule(array $overrides = [], ?User $owner = null, string $currency = 'TRY'): RecurringRule
    {
        $owner ??= $this->user;

        return RecurringRule::create([
            'user_id' => $owner->id, 'account_id' => Account::factory()->create(['user_id' => $owner->id, 'currency' => $currency])->id,
            'category_id' => Category::factory()->create(['user_id' => $owner->id])->id,
            'type' => 'expense', 'amount' => '18500.00', 'description' => 'Ev kirası',
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-01-01', ...$overrides,
        ]);
    }

    private function signIn(): void
    {
        Sanctum::actingAs($this->user, ['*']);
    }

    public function test_a_rent_is_added_from_the_candidates_and_listed(): void
    {
        $other = $this->rule(['description' => 'Spor salonu', 'amount' => '900.00']);
        $rule = $this->rule();
        $this->rule(['frequency' => 'yearly']);
        $this->signIn();
        $this->getJson(self::URL.'/candidates')->assertOk()->assertJsonPath('data', [
            ['recurring_rule_id' => $rule->id, 'name' => 'Ev kirası', 'amount' => '18500.00'],
            ['recurring_rule_id' => $other->id, 'name' => 'Spor salonu', 'amount' => '900.00'],
        ]);

        // Yanıt telefona ulaşmazsa aynı istek yeniden gönderilir.
        $body = ['recurring_rule_id' => $rule->id, 'started_on' => '2024-12-15'];
        $created = $this->postJson(self::URL, $body, ['Idempotency-Key' => 'kira-1'])->assertCreated()->json('data');
        $this->postJson(self::URL, $body, ['Idempotency-Key' => 'kira-1'])->assertCreated()->assertJsonPath('data.id', $created['id']);
        $this->postJson(self::URL, $body)->assertUnprocessable()->assertJsonValidationErrorFor('recurring_rule_id');
        $this->assertDatabaseCount('rents', 1);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', [$created]);
        $this->assertSame([
            'id' => $created['id'], 'recurring_rule_id' => $rule->id, 'name' => 'Ev kirası', 'tenant' => true, 'started_on' => '2024-12-15',
            'renewal' => [
                'date' => '2026-12-15', 'past' => false, 'next_on' => null, 'years' => 2, 'court' => false, 'notice_by' => null,
                'current' => '18500.00', 'rate' => '31.13', 'rate_kind' => 'official', 'rate_month' => '2026-11', 'needed_month' => '2026-11',
                'cap' => '24259.05', 'max_increase' => '5759.05',
            ],
            'asked' => null,
        ], $created);
    }

    public function test_a_tried_rent_is_not_saved_until_it_is_approved(): void
    {
        $rule = $this->rule();
        $rent = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $rule->id, 'started_on' => '2024-12-15']);
        $url = self::URL.'/'.$rent->id;
        $this->signIn();

        $this->postJson("$url/trial", ['asked' => '26000'])->assertOk()->assertJsonPath('data.asked', [
            'amount' => '26000.00', 'change' => '40.54', 'yearly' => '90000.00', 'over' => '1740.95', 'state' => 'ready', 'from' => '2027-01-01', 'wait_for' => null,
        ]);
        $this->postJson("$url/trial", ['asked' => '24000'])->assertOk()->assertJsonPath('data.asked.over', '0.00');
        $this->getJson(self::URL)->assertJsonPath('data.0.asked', null);
        $this->assertSame(18_500_00, $rule->fresh()->amount->minor);

        $this->putJson("$url/amount", ['amount' => '24000.00'])->assertOk()->assertJsonPath('data.asked.state', 'in_use')
            ->assertJsonPath('data.renewal.current', '18500.00')->assertJsonPath('data.renewal.past', true);
        $this->assertSame([24_000_00, 18_500_00], [$rule->fresh()->amount->minor, $rent->fresh()->raised_from_minor]);

        // Denemede elle yazılan önceki kira onayda da kullanılır.
        $this->putJson("$url/amount", ['amount' => '24500', 'rent' => '19000'])->assertOk()->assertJsonPath('data.renewal.current', '19000.00');

        $this->deleteJson($url)->assertOk();
        $this->getJson(self::URL)->assertJsonPath('data', []);
        $this->assertNotNull($rule->fresh());
    }

    public function test_the_old_period_blocks_the_approval_and_a_foreign_rent_has_no_cap(): void
    {
        $rule = $this->rule(['start_date' => '2026-12-14']);
        $rent = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $rule->id, 'started_on' => '2024-12-15']);
        $dollar = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule([], null, 'USD')->id, 'started_on' => '2024-12-15']);
        $this->signIn();

        $this->postJson(self::URL."/{$rent->id}/trial", ['asked' => '24000'])->assertJsonPath('data.asked.state', 'waiting')->assertJsonPath('data.asked.wait_for', '2026-12-14');
        $this->putJson(self::URL."/{$rent->id}/amount", ['amount' => '24000'])->assertConflict()->assertJsonPath('code', 'rent_not_ready');
        $this->assertSame(18_500_00, $rule->fresh()->amount->minor);

        $this->postJson(self::URL."/{$dollar->id}/trial", ['asked' => '24000'])->assertOk()->assertJsonPath('data.renewal', null)->assertJsonPath('data.asked', null);
        $this->putJson(self::URL."/{$dollar->id}/amount", ['amount' => '24000'])->assertConflict();
    }

    public function test_validation_and_ownership(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $stranger = User::factory()->create();
        $theirs = $this->rule([], $stranger);
        $rent = Rent::create(['user_id' => $stranger->id, 'recurring_rule_id' => $theirs->id, 'started_on' => '2024-12-15']);
        $mine = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule()->id, 'started_on' => '2024-12-15']);
        $this->signIn();

        $this->getJson(self::URL)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->postJson(self::URL, ['recurring_rule_id' => $theirs->id, 'started_on' => '2024-12-15'])->assertJsonValidationErrorFor('recurring_rule_id');
        $this->postJson(self::URL, ['recurring_rule_id' => $this->rule()->id, 'started_on' => '2026-12-11'])->assertJsonValidationErrorFor('started_on');
        $this->postJson(self::URL."/{$rent->id}/trial", ['asked' => '1'])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->putJson(self::URL."/{$rent->id}/amount", ['amount' => '1'])->assertNotFound();
        $this->deleteJson(self::URL.'/'.$rent->id)->assertNotFound();

        foreach (['0', '-5', '1.234', '24.000,00', 'abc'] as $bad) {
            $this->postJson(self::URL."/{$mine->id}/trial", ['asked' => $bad])->assertJsonValidationErrorFor('asked');
            $this->putJson(self::URL."/{$mine->id}/amount", ['amount' => $bad])->assertJsonValidationErrorFor('amount');
        }
        $this->putJson(self::URL."/{$mine->id}/amount", [])->assertJsonValidationErrorFor('amount');
        $this->postJson(self::URL."/{$mine->id}/trial", ['rate' => '200.01'])->assertJsonValidationErrorFor('rate');
        $this->assertSame([18_500_00, 18_500_00], [$theirs->fresh()->amount->minor, $mine->rule->fresh()->amount->minor]);
    }
}
