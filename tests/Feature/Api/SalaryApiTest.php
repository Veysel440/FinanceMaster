<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Maaşın API'si (ADR 0100, 0101). Brüt 100.000 TL'nin 2027 netleri: ocak 77.295,28, mart 76.545,28 TL. */
class SalaryApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/salary';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 10:00:00');
        CarbonImmutable::setTestNow('2027-03-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        Sanctum::actingAs($this->user, ['*']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $change */
    private function rule(array $change = [], ?User $user = null): RecurringRule
    {
        $user ??= $this->user;

        return RecurringRule::create([
            'user_id' => $user->id, 'account_id' => Account::factory()->create(['user_id' => $user->id])->id, 'category_id' => Category::factory()->create(['user_id' => $user->id, 'name' => 'Maaş'])->id,
            'type' => 'income', 'amount' => '77295.28', 'description' => 'Aylık maaş', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-03-28', ...$change,
        ]);
    }

    /** @param  array<string, mixed>  $change */
    private function entry(array $change = []): array
    {
        return (array) $this->putJson(self::URL.'/entries', ['month' => '2027-01', 'kind' => 'salary', 'gross' => '100000.00', ...$change])->assertOk()->json('data');
    }

    public function test_an_empty_salary_has_no_months_and_offers_no_income(): void
    {
        $this->rule();
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => [
            'year' => 2027, 'month' => 3, 'known' => true, 'months' => [], 'totals' => ['gross' => '0.00', 'net' => '0.00', 'tax' => '0.00', 'exempt' => '0.00'],
            'return_extra' => null, 'entries' => [], 'link' => null, 'candidates' => [],
        ]]);
    }

    public function test_the_same_month_is_replaced_and_every_month_is_calculated(): void
    {
        $this->entry(['gross' => '90000.00']);
        $data = $this->entry();

        $this->assertSame(1, SalaryEntry::count());
        $this->assertCount(12, $data['months']);
        $this->assertSame(['month' => 1, 'gross' => '100000.00', 'premium' => '15000.00', 'rate' => 15, 'net' => '77295.28'], collect($data['months'][0])->except('taxes')->all());
        $this->assertSame('7704.72', $data['months'][0]['taxes']);
        $this->assertSame(20, $data['months'][2]['rate']);
        $this->assertSame('76545.28', $data['months'][2]['net']);
        $this->assertSame('1200000.00', $data['totals']['gross']);
        $this->assertSame([['month' => '2027-01', 'kind' => 'salary', 'gross' => '100000.00', 'new_job' => false]], array_map(fn ($e) => collect($e)->except('id')->all(), $data['entries']));

        $left = $this->deleteJson(self::URL.'/entries/'.$data['entries'][0]['id'])->assertOk()->assertJsonPath('message', __('salary.deleted'))->json('data');
        $this->assertSame([], $left['months']);
    }

    public function test_wrong_input_is_refused(): void
    {
        foreach ([['month' => '2026-01'], ['month' => '2027-13'], ['kind' => 'bonus'], ['gross' => '-1'], ['gross' => '1.000,00'], ['kind' => 'extra', 'gross' => '0']] as $change) {
            $this->putJson(self::URL.'/entries', ['month' => '2027-01', 'kind' => 'salary', 'gross' => '1000.00', ...$change])->assertStatus(422);
        }
        $this->assertSame(0, SalaryEntry::count());

        $this->travelTo('2029-03-10 10:00:00');
        CarbonImmutable::setTestNow('2029-03-10 10:00:00');
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.known', false)->assertJsonPath('data.months', []);
        $this->putJson(self::URL.'/entries', ['month' => '2029-01', 'kind' => 'salary', 'gross' => '1000.00'])->assertJsonValidationErrors('month');
    }

    public function test_the_income_changes_only_with_the_amount_the_user_saw(): void
    {
        $rule = $this->rule();
        $this->assertSame([['id' => $rule->id, 'name' => 'Aylık maaş', 'amount' => '77295.28']], $this->entry()['candidates']);

        $link = $this->putJson(self::URL.'/link', ['recurring_rule_id' => $rule->id, 'previous_month' => false])->assertOk()->assertJsonPath('data.candidates', [])->json('data.link');
        $this->assertSame(['name' => 'Aylık maaş', 'previous_month' => false, 'state' => 'next', 'next_on' => '2027-03-28', 'amount' => '77295.28', 'net' => '76545.28'], $link);
        $this->assertSame('77295.28', $rule->fresh()->amount->toDecimal());

        $this->postJson(self::URL.'/link/apply', ['on' => '2027-03-28', 'amount' => '70000.00'])->assertConflict()->assertJsonPath('code', 'salary_changed');
        $this->postJson(self::URL.'/link/apply', ['on' => '2027-04-28', 'amount' => '76545.28'])->assertConflict();
        $this->assertSame('77295.28', $rule->fresh()->amount->toDecimal());

        foreach ([1, 2] as $try) {
            $this->postJson(self::URL.'/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'], ['Idempotency-Key' => 'maas-1'])->assertOk()->assertJsonPath('data.link.state', 'current');
        }
        $this->assertSame('76545.28', $rule->fresh()->amount->toDecimal());

        $this->deleteJson(self::URL.'/link')->assertOk()->assertJsonPath('data.link', null);
        $this->assertNotNull($rule->fresh());
        $this->postJson(self::URL.'/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'])->assertNotFound();
    }

    public function test_the_link_says_why_there_is_nothing_to_approve(): void
    {
        $rule = $this->rule();
        $this->entry();
        SalaryLink::create(['user_id' => $this->user->id, 'recurring_rule_id' => $rule->id, 'previous_month' => false]);
        $state = fn () => $this->getJson(self::URL)->assertOk()->json('data.link.state');

        $this->assertSame('next', $state());
        $this->entry(['month' => '2027-03', 'gross' => '0']);
        $this->assertSame('stopped', $state());
        SalaryEntry::query()->delete();
        $this->assertSame('unknown', $state());
        $rule->forceFill(['amount_varies' => true])->save();
        $this->assertSame('unfit', $state());
        $rule->forceFill(['paused_at' => now()])->save();
        $this->assertSame('paused', $state());
    }

    public function test_another_users_salary_and_income_stay_out_of_reach(): void
    {
        $other = User::factory()->create();
        $entry = SalaryEntry::create(['user_id' => $other->id, 'month' => '2027-01-01', 'kind' => 'salary', 'gross_minor' => 10_000_000]);
        $foreign = $this->rule([], $other);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.entries', []);
        $this->deleteJson(self::URL.'/entries/'.$entry->id)->assertNotFound();
        $this->putJson(self::URL.'/link', ['recurring_rule_id' => $foreign->id, 'previous_month' => false])->assertJsonValidationErrors('recurring_rule_id');
        $this->assertSame([1, 0], [SalaryEntry::count(), SalaryLink::count()]);

        $this->app['auth']->forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
