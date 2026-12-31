<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\FuelFill;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Araç takibinin ve yakıt bilgisinin API'si (ADR 0089, 0090). */
class VehicleApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/vehicles';

    private const ENTRIES = '/api/v1/transactions';

    private User $user;

    private Account $account;

    private Category $category;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
        $this->project = Project::create(['user_id' => $this->user->id, 'name' => 'Araba giderleri', 'kind' => Project::ONGOING]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function signIn(): void
    {
        Sanctum::actingAs($this->user, ['*']);
    }

    private function vehicle(array $overrides = []): Vehicle
    {
        return Vehicle::create(['user_id' => $this->user->id, 'name' => 'Araba', 'mtv' => true, 'project_id' => $this->project->id, ...$overrides]);
    }

    /** @return array<string, mixed> */
    private function entry(array $overrides = []): array
    {
        return ['type' => 'expense', 'account_id' => $this->account->id, 'category_id' => $this->category->id, 'amount' => '2000.00', 'date' => '2026-12-01', ...$overrides];
    }

    /** @return array<string, mixed> */
    private function fuel(Vehicle $car, int $km, array $overrides = []): array
    {
        return $this->entry(['fuel_vehicle_id' => $car->id, 'fuel_km' => $km, 'fuel_litres' => '40.00', 'fuel_full' => true, ...$overrides]);
    }

    public function test_a_vehicle_is_added_once_with_its_last_days(): void
    {
        $this->signIn();
        $body = ['name' => 'Araba', 'mtv' => true, 'mtv_amount' => '2850.50', 'inspection_on' => '2026-12-15', 'casco_on' => '2026-12-01', 'project_id' => $this->project->id];
        $data = $this->postJson(self::URL, $body, ['Idempotency-Key' => 'arac-1'])->assertCreated()->json('data');
        $this->postJson(self::URL, $body, ['Idempotency-Key' => 'arac-1'])->assertCreated();

        $this->assertDatabaseCount('vehicles', 1);
        $this->assertSame([
            'id' => $data['id'], 'name' => 'Araba', 'project_id' => $this->project->id, 'project' => 'Araba giderleri', 'mtv' => true, 'mtv_amount' => '2850.50',
            'mtv_current' => ['due' => '2027-02-01', 'paid' => false], 'inspection_on' => '2026-12-15', 'exhaust_on' => null, 'insurance_on' => null, 'casco_on' => '2026-12-01', 'closed_on' => null,
            'deadlines' => [
                ['kind' => 'mtv', 'until' => '2027-02-01', 'left' => 53],
                ['kind' => 'inspection_on', 'until' => '2026-12-15', 'left' => 5],
                ['kind' => 'exhaust_on', 'until' => null, 'left' => null],
                ['kind' => 'insurance_on', 'until' => null, 'left' => null],
                ['kind' => 'casco_on', 'until' => '2026-12-01', 'left' => -9],
            ],
            'costs' => [], 'fuel' => null,
        ], $data);
    }

    public function test_the_tax_instalment_is_marked_and_a_stale_screen_is_rejected(): void
    {
        $url = self::URL.'/'.$this->vehicle()->id.'/mtv';
        $this->signIn();

        $this->putJson($url, ['due' => '2027-02-01', 'paid' => true])->assertOk()->assertJsonPath('data.mtv_current.paid', true)->assertJsonPath('data.deadlines.0.until', '2027-08-02');
        $this->putJson($url, ['due' => '2027-02-01', 'paid' => false])->assertOk()->assertJsonPath('data.mtv_current.paid', false);
        $this->putJson($url, ['due' => '2026-07-31', 'paid' => true])->assertUnprocessable()->assertJsonValidationErrorFor('due');
        $this->putJson(self::URL.'/'.$this->vehicle(['mtv' => false])->id.'/mtv', ['due' => '2027-02-01', 'paid' => true])->assertUnprocessable();
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(0, Vehicle::whereNotNull('mtv_paid_due')->count());
    }

    public function test_it_is_corrected_closed_reopened_and_deleted(): void
    {
        $car = $this->vehicle(['mtv_minor' => 100]);
        $url = self::URL.'/'.$car->id;
        $this->signIn();

        $this->putJson($url, ['name' => 'Motor', 'mtv' => false, 'project_id' => null])->assertOk()
            ->assertJsonPath('data.name', 'Motor')->assertJsonPath('data.mtv_current', null)->assertJsonPath('data.mtv_amount', null)->assertJsonPath('data.project', null)->assertJsonCount(4, 'data.deadlines');
        $this->vehicle(['name' => 'Öbürü']);
        $this->putJson("$url/closed", ['closed' => true])->assertOk()->assertJsonPath('data.closed_on', '2026-12-10');
        $this->assertSame(['Öbürü', 'Motor'], array_column($this->getJson(self::URL)->assertOk()->json('data'), 'name'));
        $this->putJson("$url/closed", ['closed' => false])->assertOk()->assertJsonPath('data.closed_on', null);
        $this->putJson("$url/closed", [])->assertJsonValidationErrorFor('closed');
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('vehicles', 1);
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_fuel_is_written_with_the_expense_and_the_vehicle_shows_the_result(): void
    {
        $car = $this->vehicle();
        $this->signIn();
        $this->postJson(self::ENTRIES, $this->fuel($car, 45000, ['date' => '2026-11-05']))->assertCreated();
        $body = $this->fuel($car, 45560, ['fuel_litres' => 39.5, 'amount' => '2080.00', 'date' => '2026-11-20T09:30:00']);
        $made = $this->postJson(self::ENTRIES, $body, ['Idempotency-Key' => 'yakit-1'])->assertCreated()
            ->assertJsonPath('data.fuel', ['vehicle_id' => $car->id, 'km' => 45560, 'litres' => '39.50', 'full' => true])
            ->assertJsonPath('data.project_id', $this->project->id)->json('data');
        $this->postJson(self::ENTRIES, $body, ['Idempotency-Key' => 'yakit-1'])->assertCreated();
        $this->postJson(self::ENTRIES, $this->entry())->assertCreated()->assertJsonPath('data.fuel', null);
        $this->assertDatabaseCount('fuel_fills', 2);

        $this->assertSame([$made['fuel'], null], array_column(collect($this->getJson(self::ENTRIES)->json('data'))->whereIn('date', ['2026-11-20', '2026-12-01'])->sortBy('date')->values()->all(), 'fuel'));

        $data = $this->getJson(self::URL)->assertOk()->json('data.0');
        $this->assertSame([['currency' => 'TRY', 'net' => '4080.00', 'monthly' => '4080.00', 'averaged_months' => 1]], $data['costs']);
        $fills = $data['fuel']['fills'];
        unset($data['fuel']['fills']);
        // 39,50 L / 560 km = 7,05 → 7,1; 2.080 TL / 560 km = 3,71.
        $this->assertSame(['average' => '7.1', 'latest' => '7.1', 'km' => 560, 'currency' => 'TRY', 'per_km' => '3.71', 'total_per_km' => '3.71', 'total_km' => 560, 'from' => '2026-11-05', 'to' => '2026-11-20', 'count' => 2], $data['fuel']);
        $this->assertSame(['transaction_id' => $made['id'], 'date' => '2026-11-20', 'km' => 45560, 'litres' => '39.50', 'full' => true, 'amount' => '2080.00', 'currency' => 'TRY'], $fills[0]);
        $this->assertSame(45000, $fills[1]['km']);
    }

    public function test_fuel_is_kept_changed_and_removed_with_an_edit(): void
    {
        $car = $this->vehicle();
        $this->signIn();
        $url = self::ENTRIES.'/'.$this->postJson(self::ENTRIES, $this->fuel($car, 45000))->json('data.id');

        // Yakıt alanlarını bilmeyen eski istemci kaydı silmez.
        $this->putJson($url, $this->entry(['description' => 'Benzin']))->assertOk()->assertJsonPath('data.fuel.km', 45000);
        $this->putJson($url, $this->fuel($car, 45100, ['fuel_full' => false]))->assertOk()->assertJsonPath('data.fuel', ['vehicle_id' => $car->id, 'km' => 45100, 'litres' => '40.00', 'full' => false]);
        $this->putJson($url, $this->entry(['fuel_vehicle_id' => null]))->assertOk()->assertJsonPath('data.fuel', null);
        $this->putJson($url, $this->fuel($car, 45100))->assertOk();
        $this->putJson($url, $this->entry(['type' => 'income']))->assertOk()->assertJsonPath('data.fuel', null);
        $this->assertDatabaseCount('fuel_fills', 0);

        $this->postJson(self::ENTRIES, $this->fuel($car, 45000, ['type' => 'income']))->assertCreated()->assertJsonPath('data.fuel', null)->assertJsonPath('data.project_id', null);
    }

    public function test_validation_and_ownership(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $theirs = Vehicle::create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının', 'mtv' => true]);
        $car = $this->vehicle();
        $this->signIn();

        $this->assertSame([$car->id], array_column($this->getJson(self::URL)->json('data'), 'id'));
        $body = ['name' => 'x', 'mtv' => true];
        $url = self::URL.'/'.$theirs->id;
        $this->putJson($url, $body)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->putJson("$url/mtv", ['due' => '2027-02-01', 'paid' => true])->assertNotFound();
        $this->putJson("$url/closed", ['closed' => true])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $limited = Project::create(['user_id' => $this->user->id, 'name' => 'Tatil', 'kind' => Project::LIMITED]);
        foreach (['name' => '', 'mtv' => 'x', 'mtv_amount' => '2.850,50', 'inspection_on' => '15.12.2026', 'project_id' => $limited->id] as $field => $bad) {
            $this->postJson(self::URL, [...$body, $field => $bad])->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }

        foreach (['fuel_vehicle_id' => $theirs->id, 'fuel_km' => '45.230,5', 'fuel_litres' => '38,45', 'fuel_full' => 'x'] as $field => $bad) {
            $this->postJson(self::ENTRIES, $this->fuel($car, 45000, [$field => $bad]))->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }
        $this->postJson(self::ENTRIES, $this->entry(['fuel_vehicle_id' => $car->id]))->assertUnprocessable()->assertJsonValidationErrors(['fuel_km', 'fuel_litres']);
        $this->postJson(self::ENTRIES, $this->fuel($car, 45000, ['date' => '2026-11-01']))->assertCreated();
        $this->postJson(self::ENTRIES, $this->fuel($car, 44999))->assertUnprocessable()->assertJsonValidationErrorFor('fuel_km');
        $this->assertSame([1, 1], [Transaction::count(), FuelFill::count()]);
        $this->assertDatabaseCount('vehicles', 2);
    }
}
