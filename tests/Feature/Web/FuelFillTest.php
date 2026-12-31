<?php

namespace Tests\Feature\Web;

use App\Actions\Transactions\ReverseTransaction;
use App\Models\Account;
use App\Models\Category;
use App\Models\FuelFill;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Users\AccountEraser;
use App\Services\Vehicles\FuelReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Yakıt ve kilometre (ADR 0090): giderle birlikte kayıt, tüketim, kilometre başına maliyet, yetki. */
class FuelFillTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    private Project $project;

    private Vehicle $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Akaryakıt']);
        $this->project = Project::create(['user_id' => $this->user->id, 'name' => 'Araba giderleri', 'kind' => Project::ONGOING]);
        $this->car = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Araba', 'project_id' => $this->project->id]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'type' => 'expense', 'account_id' => $this->account->id, 'category_id' => $this->category->id, 'amount' => '2.000,00', 'date' => '2026-12-01',
            'fuel_vehicle_id' => $this->car->id, 'fuel_km' => '45.230', 'fuel_litres' => '38,45', 'fuel_full' => '1', ...$overrides];
    }

    private function fill(string $date, int $km, int $centilitres, int $lira, bool $full = true, array $transaction = []): Transaction
    {
        $tx = $this->spend($date, $lira, $transaction);
        FuelFill::create(['vehicle_id' => $this->car->id, 'transaction_id' => $tx->id, 'odometer_km' => $km, 'centilitres' => $centilitres, 'is_full' => $full]);

        return $tx;
    }

    private function spend(string $date, int $lira, array $overrides = []): Transaction
    {
        return Transaction::factory()->expense()->create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->category->id, 'project_id' => $this->project->id, 'amount' => (string) $lira, 'date' => $date, ...$overrides]);
    }

    public function test_fuel_is_saved_with_the_expense_and_goes_to_the_vehicles_project(): void
    {
        $this->get('/transactions/yeni?arac='.$this->car->id)->assertOk()->assertSeeText('Yakıt aldım')->assertSee('<option value="'.$this->car->id.'" selected', false);
        $form = $this->form();
        $this->post('/transactions', $form)->assertSessionHasNoErrors()->assertRedirect('/transactions');
        $this->post('/transactions', $form);

        $tx = Transaction::sole();
        $fill = FuelFill::sole();
        $this->assertSame([$this->car->id, $tx->id, 45230, 3845, true], [$fill->vehicle_id, $fill->transaction_id, $fill->odometer_km, $fill->centilitres, $fill->is_full]);
        $this->assertSame($this->project->id, $tx->project_id);

        // Seçilen proje korunur; projenin bitiminden sonraki gider ona yazılmaz.
        $other = Project::create(['user_id' => $this->user->id, 'name' => 'Tatil', 'kind' => Project::LIMITED]);
        $this->post('/transactions', $this->form(['project_id' => $other->id, 'date' => '2026-12-02']));
        $this->assertSame($other->id, Transaction::latest('id')->first()->project_id);
        $this->project->update(['ends_on' => '2026-12-01']);
        $this->post('/transactions', $this->form(['date' => '2026-12-03']));
        $this->assertNull(Transaction::latest('id')->first()->project_id);
    }

    public function test_an_ordinary_expense_saves_no_fuel_and_the_section_needs_a_vehicle(): void
    {
        $this->post('/transactions', $this->form(['fuel_vehicle_id' => '', 'fuel_km' => 'abc', 'fuel_litres' => '']))->assertSessionHasNoErrors();
        $this->post('/transactions', $this->form(['type' => 'income']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('fuel_fills', 0);
        $this->assertNull(Transaction::latest('id')->first()->project_id);

        $this->car->update(['closed_on' => '2026-12-01']);
        $this->get('/transactions/yeni')->assertOk()->assertDontSeeText('Yakıt aldım');
    }

    public function test_fuel_is_edited_removed_and_deleted_with_the_expense(): void
    {
        $tx = $this->fill('2026-12-01', 45230, 3845, 2000);
        $url = '/transactions/'.$tx->id;
        $this->get($url.'/duzenle')->assertOk()->assertSee('value="45230"', false)->assertSee('value="38,45"', false);

        $this->put($url, $this->form(['fuel_km' => '45300', 'fuel_full' => '0', 'project_id' => '']))->assertSessionHasNoErrors();
        $this->assertSame([45300, false, null], [FuelFill::sole()->odometer_km, FuelFill::sole()->is_full, $tx->fresh()->project_id]);

        // Alan hiç gönderilmediyse kayıt korunur, araç boşaltılırsa kalkar.
        $this->put($url, collect($this->form())->reject(fn ($v, $k) => str_starts_with($k, 'fuel_'))->all())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fuel_fills', 1);
        $this->put($url, $this->form(['fuel_vehicle_id' => '']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fuel_fills', 0);

        $this->put($url, $this->form());
        $this->assertDatabaseCount('fuel_fills', 1);
        $tx->fresh()->delete();
        $this->assertDatabaseCount('fuel_fills', 0);
    }

    public function test_the_odometer_cannot_go_back(): void
    {
        $this->fill('2026-11-01', 45000, 4000, 2000);
        $middle = $this->fill('2026-11-15', 45500, 4000, 2000);
        $this->fill('2026-12-01', 46000, 4000, 2000);
        $post = fn (string $date, string $km) => $this->post('/transactions', $this->form(['date' => $date, 'fuel_km' => $km]));

        $post('2026-11-10', '44.999')->assertSessionHasErrors(['fuel_km' => 'Daha önceki bir kayıtta 45000 km yazılı; kilometre bundan az olamaz.']);
        $post('2026-11-10', '45.501')->assertSessionHasErrors(['fuel_km' => 'Daha sonraki bir kayıtta 45500 km yazılı; kilometre bundan çok olamaz.']);
        $this->assertDatabaseCount('transactions', 3);
        $post('2026-11-10', '45.200')->assertSessionHasNoErrors();
        // Kaydın kendisiyle karşılaştırılmaz.
        $this->put('/transactions/'.$middle->id, $this->form(['date' => '2026-11-15', 'fuel_km' => '45300']))->assertSessionHasNoErrors();
        // Başka aracın göstergesi bağlamaz.
        $second = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Motor']);
        $this->post('/transactions', $this->form(['fuel_vehicle_id' => $second->id, 'fuel_km' => '100']))->assertSessionHasNoErrors();
    }

    public function test_invalid_fuel_or_another_users_vehicle_saves_nothing(): void
    {
        $foreign = Vehicle::create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının']);
        $this->get('/transactions/yeni?arac='.$foreign->id)->assertOk()->assertDontSeeText('Başkasının');
        $this->post('/transactions', $this->form(['fuel_vehicle_id' => $foreign->id]))->assertSessionHasErrors('fuel_vehicle_id');
        $this->post('/transactions', $this->form(['fuel_km' => '', 'fuel_litres' => '0']))->assertSessionHasErrors(['fuel_km', 'fuel_litres']);
        $this->post('/transactions', $this->form(['fuel_km' => '45230,5', 'fuel_litres' => '1000']))->assertSessionHasErrors(['fuel_km', 'fuel_litres']);
        $this->post('/transactions', $this->form(['fuel_vehicle_id' => ['x'], 'fuel_km' => ['x'], 'fuel_full' => ['x']]))->assertSessionHasErrors('fuel_vehicle_id');
        $this->get('/transactions/yeni')->assertOk();
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('fuel_fills', 0);
    }

    public function test_consumption_is_worked_out_between_full_tanks(): void
    {
        $this->fill('2026-10-01', 9900, 1000, 500, full: false);
        $this->fill('2026-10-05', 10000, 5000, 2500);
        $this->assertSame([null, null, null], $this->report('average', 'latest', 'per_km'));

        $this->fill('2026-10-20', 10300, 1000, 520, full: false);
        $this->fill('2026-11-01', 10600, 3200, 1700);
        $this->fill('2026-11-20', 11100, 4000, 2180);
        $this->fill('2026-12-01', 11200, 500, 300, full: false);

        // (10 + 32 + 40) L / 1.100 km = 7,45 → 7,5; son depo 40 L / 500 km = 8,0. (520 + 1.700 + 2.180) TL / 1.100 km = 4,00.
        $this->assertSame([75, 80, 1100, 400], $this->report('average', 'latest', 'km', 'per_km'));
        $this->get('/vehicles')->assertOk()->assertSeeText("100 km'de ortalama 7,5 litre", false)->assertSeeText('1.100 km yolda')->assertSeeText('son depo 8,0 litre')->assertSeeText('Yakıt kayıtları (6)')->assertSeeText('depo dolmadı');
    }

    public function test_total_cost_per_km_counts_the_whole_project_between_the_first_and_last_entry(): void
    {
        $this->spend('2026-09-15', 9000);
        $this->fill('2026-10-01', 10000, 4000, 2000);
        $this->spend('2026-10-10', 3000);
        $this->fill('2026-11-01', 11000, 4000, 2000, transaction: ['project_id' => null]);
        $this->spend('2026-11-02', 7000);

        // İlk alış, öncesi ve sonrası girmez; projeye bağlanmamış yakıt girer: (3.000 + 2.000) / 1.000 km.
        $this->assertSame([500, 1000], $this->report('total_per_km', 'total_km'));
        $this->car->update(['project_id' => null]);
        $this->assertSame([null, 200], $this->report('total_per_km', 'per_km'));
    }

    public function test_refunds_are_deducted_and_mixed_currencies_show_no_cost(): void
    {
        $this->fill('2026-10-01', 10000, 4000, 2000);
        $half = $this->fill('2026-11-01', 11000, 5000, 2000);
        $void = $this->fill('2026-11-05', 11500, 5000, 2000);
        $refund = fn (Transaction $tx, string $amount) => app(ReverseTransaction::class)->refund($tx, ['amount' => $amount, 'date' => '2026-11-06']);
        $refund($half, '500');
        $refund($void, '2000');
        $this->assertSame([50, 150, 150, 1000], $this->report('average', 'per_km', 'total_per_km', 'km'));

        $dollars = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->fill('2026-12-01', 12000, 5000, 60, transaction: ['account_id' => $dollars->id]);
        $this->assertSame([50, null, null], $this->report('average', 'per_km', 'total_per_km'));
        $this->get('/vehicles')->assertOk()->assertDontSeeText('Kilometrede');
    }

    public function test_fuel_is_exported_and_erased_with_the_account(): void
    {
        $tx = $this->fill('2026-12-01', 45230, 3805, 2000);
        $doc = json_decode($this->post('/profile/veriler', ['password' => 'password'])->assertOk()->streamedContent() ?: '{}', true);
        $this->assertSame([['transaction_id' => $tx->id, 'odometer_km' => 45230, 'litres' => '38.05', 'full' => true]], $doc['vehicles'][0]['fuel']);

        app(AccountEraser::class)->erase($this->user);
        $this->assertDatabaseCount('fuel_fills', 0);
    }

    public function test_the_texts_are_translated(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->fill('2026-10-01', 10000, 4000, 2000);
        $this->fill('2026-11-01', 11000, 5000, 2000);
        $this->get('/vehicles')->assertOk()->assertSeeText('5.0 litres per 100 km on average')->assertSeeText('over 1,000 km')->assertDontSeeText('vehicle.fuel');
        $this->get('/transactions/yeni')->assertOk()->assertSeeText('I bought fuel')->assertDontSeeText('vehicle.fuel');
    }

    /** @return list<mixed> */
    private function report(string ...$keys): array
    {
        $report = FuelReport::of($this->car->fresh());

        return array_map(fn (string $key) => $report[$key], $keys);
    }
}
