<?php

namespace Tests\Feature\Web;

use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Araç takibi (ADR 0089): son günler, MTV taksiti, projeden maliyet, yetki. */
class VehiclePageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/vehicles';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2026-12-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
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

    /** @param  array<string, mixed>  $overrides */
    private function vehicle(array $overrides = []): Vehicle
    {
        return Vehicle::create(['user_id' => $this->user->id, 'name' => 'Araba', 'mtv' => true, ...$overrides]);
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'name' => 'Araba', 'mtv' => '1', ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function project(array $overrides = []): Project
    {
        return Project::create(['user_id' => $this->user->id, 'name' => 'Araba giderleri', 'kind' => Project::ONGOING, ...$overrides]);
    }

    private function open(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get(self::URL.$query)->assertOk();
    }

    /** @param  list<string>  $dues */
    #[DataProvider('taxYears')]
    public function test_tax_is_due_at_the_end_of_january_and_july_moved_off_weekends(string $from, string $to, array $dues): void
    {
        $this->assertSame($dues, array_map(fn (CarbonImmutable $d) => $d->toDateString(), Vehicle::mtvDues(CarbonImmutable::parse($from), CarbonImmutable::parse($to))));
    }

    /** @return array<string, array{string, string, list<string>}> */
    public static function taxYears(): array
    {
        return [
            'pazar ve cumartesi' => ['2027-01-01', '2027-12-31', ['2027-02-01', '2027-08-02']],
            'cumartesi ve hafta içi' => ['2026-01-01', '2026-12-31', ['2026-02-02', '2026-07-31']],
            'hafta içi' => ['2028-01-01', '2028-12-31', ['2028-01-31', '2028-07-31']],
            'iki uç dâhil' => ['2027-02-01', '2027-08-02', ['2027-02-01', '2027-08-02']],
            'şubata kayan taksit' => ['2027-02-01', '2027-02-28', ['2027-02-01']],
            'yıl aşan aralık' => ['2027-08-03', '2028-01-31', ['2028-01-31']],
        ];
    }

    public function test_the_last_day_still_counts_and_a_passed_day_stays_visible(): void
    {
        $this->vehicle(['inspection_on' => '2026-12-15', 'casco_on' => '2026-12-01', 'mtv_minor' => 285050]);
        $this->open()->assertSeeText('5 gün kaldı')->assertSeeText('1 Aralık 2026 günü bitti')->assertSeeText('Tarih yazılmadı')
            ->assertSeeText('53 gün kaldı')->assertSeeText('1 Şubat 2027')->assertSeeText('2.850,50');

        $this->at('2026-12-15');
        $this->open()->assertSeeText('Bugün son gün');
        $this->at('2026-12-16');
        $this->open()->assertSeeText('15 Aralık 2026 günü bitti')->assertDontSeeText('Bugün son gün');
    }

    public function test_the_nearest_deadline_is_on_top(): void
    {
        $this->vehicle(['name' => 'Muaf', 'mtv' => false]);
        $this->vehicle(['name' => 'MTV sırada']);
        $this->vehicle(['name' => 'Sigortası yakın', 'insurance_on' => '2026-12-20']);
        $this->vehicle(['name' => 'Muayenesi geçmiş', 'inspection_on' => '2026-11-01']);

        $this->open()->assertSeeTextInOrder(['Muayenesi geçmiş', 'Sigortası yakın', 'MTV sırada', 'Muaf']);
    }

    public function test_a_tax_instalment_is_marked_paid_and_an_old_page_cannot_mark_the_next_one(): void
    {
        $v = $this->vehicle();
        $mark = fn (string $due, string $paid = '1') => $this->actingAs($this->user)->put(self::URL."/{$v->id}/mtv", ['due' => $due, 'paid' => $paid]);

        $mark('2027-02-01')->assertSessionHasNoErrors();
        $mark('2027-02-01');
        $this->assertSame('2027-02-01', $v->fresh()->mtv_paid_due->toDateString());
        $this->open()->assertSeeText('Son günü 1 Şubat 2027 olan taksit ödendi.')->assertSeeText('2 Ağustos 2027');
        $this->assertDatabaseCount('transactions', 0);

        // Yanlışlıkla işaretlenen geri alınır; gelecek taksit önceden işaretlenemez.
        $mark('2027-02-01', '0');
        $this->assertNull($v->fresh()->mtv_paid_due);
        $mark('2027-08-02')->assertSessionHasErrors('form');

        $this->at('2027-02-02');
        $mark('2027-02-01')->assertSessionHasErrors('form');
        $this->assertNull($v->fresh()->mtv_paid_due);
        $this->open()->assertSeeText('2 Ağustos 2027');
    }

    public function test_the_monthly_cost_is_read_from_the_linked_project(): void
    {
        $project = $this->project();
        foreach (['2026-10-05' => 300000, '2026-11-20' => 100000, '2026-12-02' => 999900] as $date => $minor) {
            Transaction::factory()->expense()->create(['user_id' => $this->user->id, 'project_id' => $project->id, 'amount' => $minor / 100, 'currency' => 'TRY', 'date' => $date]);
        }
        $v = $this->vehicle(['project_id' => $project->id]);

        // İçinde bulunulan ay ortalamaya girmez: (3.000 + 1.000) / 2.
        $this->open()->assertSeeText('Ayda ortalama')->assertSeeText('2.000,00')->assertSeeText('son 2 bitmiş ay')->assertSeeText('Giderleri gör: Araba giderleri');

        $project->delete();
        $this->assertNull($v->fresh()->project_id);
        $this->open()->assertSeeText('projeyi bağlarsan');
    }

    public function test_only_the_users_own_ongoing_project_can_be_linked(): void
    {
        $limited = $this->project(['name' => 'Tatil', 'kind' => Project::LIMITED]);
        $foreign = Project::create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının', 'kind' => Project::ONGOING]);
        $own = $this->project();

        $this->open()->assertSeeText('Araba giderleri')->assertDontSeeText('Tatil')->assertDontSeeText('Başkasının');
        foreach ([$limited->id, $foreign->id, 999999] as $id) {
            $this->post(self::URL, $this->form(['project_id' => $id]))->assertSessionHasErrors('project_id');
        }
        $this->post(self::URL, $this->form(['project_id' => $own->id]))->assertRedirect(self::URL);
        $this->assertSame($own->id, Vehicle::sole()->project_id);
    }

    public function test_a_vehicle_is_added_edited_closed_reopened_and_deleted(): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->form(['inspection_on' => '2027-05-04', 'mtv_amount' => '2.850,50']))->assertRedirect(self::URL);
        $v = Vehicle::sole();
        $this->assertSame([285050, '2027-05-04', null], [$v->mtv_minor, $v->inspection_on->toDateString(), $v->casco_on]);

        $this->open('?duzenle='.$v->id)->assertSeeText('Aracı düzelt')->assertSee('value="2850,50"', false)->assertSee('value="2027-05-04"', false);
        $this->put(self::URL.'/'.$v->id, $this->form(['name' => 'Aile arabası', 'mtv' => '0', 'inspection_on' => '', 'mtv_amount' => '', 'casco_on' => '2027-03-01']))->assertRedirect(self::URL);
        $v->refresh();
        $this->assertSame(['Aile arabası', false, null, null, '2027-03-01'], [$v->name, $v->mtv, $v->mtv_minor, $v->inspection_on, $v->casco_on->toDateString()]);
        $this->open()->assertDontSeeText('MTV taksitini ödedim');

        $this->put(self::URL."/{$v->id}/kapat", ['closed' => '1'])->assertRedirect(self::URL);
        $this->assertSame('2026-12-10', $v->fresh()->closed_on->toDateString());
        $this->open()->assertSeeText('İzlenmeyenler (1)')->assertDontSeeText('1 Mart 2027');
        $this->put(self::URL."/{$v->id}/kapat", ['closed' => '0']);
        $this->assertNull($v->fresh()->closed_on);

        // JavaScript çalışmadıysa silmeden önce onay sayfası gelir.
        $this->delete(self::URL.'/'.$v->id)->assertOk();
        $this->assertModelExists($v);
        $this->delete(self::URL.'/'.$v->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->assertModelMissing($v);
    }

    public function test_sending_the_form_twice_adds_one_vehicle_and_the_number_is_limited(): void
    {
        $form = $this->form();
        $this->actingAs($this->user)->post(self::URL, $form)->assertRedirect(self::URL);
        $this->post(self::URL, $form);
        $this->assertDatabaseCount('vehicles', 1);

        for ($i = 1; $i < Vehicle::MAX_PER_USER; $i++) {
            $this->vehicle();
        }
        $this->post(self::URL, $this->form())->assertSessionHasErrors('name');
        $this->assertDatabaseCount('vehicles', Vehicle::MAX_PER_USER);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->user)->post(self::URL, ['_once' => Str::random(40)])->assertSessionHasErrors(['name', 'mtv']);
        $this->post(self::URL, $this->form(['name' => str_repeat('a', 81), 'inspection_on' => '04.05.2027', 'casco_on' => '2100-01-01', 'mtv_amount' => '-5', 'project_id' => ['x']]))
            ->assertSessionHasErrors(['name', 'inspection_on', 'casco_on', 'mtv_amount', 'project_id']);
        $this->assertDatabaseCount('vehicles', 0);
        $this->open()->assertOk();
    }

    public function test_another_users_vehicle_is_not_found_and_guests_sign_in(): void
    {
        $v = $this->vehicle();
        $this->actingAs(User::factory()->create());
        $this->get(self::URL.'?duzenle='.$v->id)->assertOk()->assertDontSee('value="Araba"', false);
        $this->put(self::URL.'/'.$v->id, $this->form(['name' => 'Ele geçirildi']))->assertNotFound();
        $this->put(self::URL."/{$v->id}/mtv", ['due' => '2027-02-01', 'paid' => '1'])->assertNotFound();
        $this->put(self::URL."/{$v->id}/kapat", ['closed' => '1'])->assertNotFound();
        $this->delete(self::URL.'/'.$v->id, ['_confirmed' => '1'])->assertNotFound();
        $this->assertSame(['Araba', null, null], [$v->fresh()->name, $v->fresh()->closed_on, $v->fresh()->mtv_paid_due]);

        auth()->logout();
        $this->get(self::URL)->assertRedirect('/login');
    }

    public function test_the_page_is_translated(): void
    {
        $this->vehicle(['inspection_on' => '2026-12-11']);
        $this->user->update(['locale' => 'en']);

        $this->open()->assertSeeText('1 day left')->assertSeeText('53 days left')->assertSeeText('I paid the MTV instalment')->assertDontSeeText('vehicle.form')->assertDontSeeText('vehicle.rules')->assertDontSeeText('vehicle.rows');
    }
}
