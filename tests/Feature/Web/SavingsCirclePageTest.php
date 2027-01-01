<?php

namespace Tests\Feature\Web;

use App\Models\SavingsCircle;
use App\Models\User;
use App\Services\Circles\SavingsCircles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Gün takibi (ADR 0093): dönemler, alacak ve borç, düzeltme, yetki. */
class SavingsCirclePageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/savings-circles';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> On kişilik çeyrek günü, sıra dördüncü ayda. */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'name' => 'Komşular', 'asset' => 'quarter', 'quantity' => '1', 'rounds' => '10', 'shares' => '1', 'turns' => '4', 'frequency' => 'monthly', 'starts_on' => '2026-10-31', ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function circle(array $overrides = []): SavingsCircle
    {
        $this->actingAs($this->user)->post(self::URL, $this->form($overrides))->assertSessionHasNoErrors()->assertRedirect(self::URL);

        return SavingsCircle::latest('id')->firstOrFail();
    }

    private function mark(SavingsCircle $circle, int $number, bool $done = true): void
    {
        $this->put(self::URL."/{$circle->id}/donemler/{$number}/isaret", ['done' => $done ? '1' : '0'])->assertRedirect(self::URL.'#gun-'.$circle->id);
    }

    public function test_balance_is_a_claim_before_the_turn_and_a_debt_after_it(): void
    {
        $circle = $this->circle();
        $this->assertSame(['2026-10-31', '2026-11-30', '2026-12-31', '2027-01-31', '2027-02-28'], $circle->rounds->take(5)->map(fn ($r) => $r->due_on->toDateString())->all());
        $this->get(self::URL)->assertOk()->assertSeeText('Her ay 1 çeyrek, 10 hisse')->assertSeeText('Günü geçen 2 dönemi işaretlemedin')->assertSeeText('Alacağın da borcun da yok')
            ->assertSeeText('21 gün sonra')->assertSeeText('1 çeyrek vereceksin')->assertSeeText('31 Ocak 2027');

        $this->put(self::URL."/{$circle->id}/gecmis")->assertRedirect();
        $this->mark($circle, 3);
        // İşaretlemeden sonra dönem listesi açık gelir, sayfa yeniden açılınca kapanır.
        $this->assertMatchesRegularExpression('/<details[^>]*pt-3"\s+open/', (string) $this->get(self::URL)->getContent());
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*pt-3"\s+open/', (string) $this->get(self::URL)->getContent());
        $this->get(self::URL)->assertSeeText('3 çeyrek alacağın var')->assertSeeText('Sıra sende: eline 9 çeyrek geçecek')->assertDontSeeText('işaretlemedin');

        $this->mark($circle, 4);
        $this->mark($circle, 4); // İki kez basmak ikinci kez saymaz.
        $this->get(self::URL)->assertSeeText('6 çeyrek borcun kaldı');
        $this->mark($circle, 4, false);
        $this->get(self::URL)->assertSeeText('3 çeyrek alacağın var');

        foreach (range(4, 10) as $number) {
            $this->mark($circle, $number);
        }
        $this->assertSame(0, $circle->fresh()->balance());
        $this->get(self::URL)->assertSeeText('Biten günler (1)')->assertSeeText('Bir gün ekle');
        // Erken verilen bugünün, geç işaretlenen toplanmanın günüyle yazılır.
        $this->assertSame(['2026-10-31', '2026-12-10'], [$circle->fresh()->rounds[0]->done_on->toDateString(), $circle->fresh()->rounds[2]->done_on->toDateString()]);
    }

    /** @param  array<string, mixed>  $form */
    #[DataProvider('circles')]
    public function test_every_circle_closes_at_zero(array $form, string $given, string $taken): void
    {
        $circle = $this->circle($form);
        $this->get(self::URL)->assertOk()->assertSeeText('−'.$given)->assertSeeText('+'.$taken);
        foreach ($circle->rounds as $round) {
            $this->mark($circle, $round->number);
        }
        $this->assertSame(0, $circle->fresh()->balance());
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function circles(): array
    {
        return [
            'TL' => [['asset' => 'try', 'quantity' => '5.000'], '₺5.000,00', '₺45.000,00'],
            'gram' => [['asset' => 'gold', 'quantity' => '2,5', 'rounds' => '4', 'turns' => '1'], '2,5 gr altın', '7,5 gr altın'],
            'iki hisse' => [['rounds' => '10', 'shares' => '2', 'turns' => '3, 9'], '2 çeyrek', '8 çeyrek'],
            'dolar, iki haftada bir' => [['asset' => 'usd', 'quantity' => '100,50', 'frequency' => 'biweekly'], '$100,50', '$904,50'],
        ];
    }

    public function test_value_uses_the_buying_price_for_a_claim_and_the_selling_price_for_a_debt(): void
    {
        config(['market.enabled' => true]);
        $row = ['symbol' => 'quarter', 'buy' => 10_000_0000, 'sell' => 10_200_0000, 'change' => 0, 'source' => 'truncgil', 'quoted_at' => now()->utc(), 'fetched_at' => now()->utc()];
        DB::table('market_rates')->insert($row);
        $circle = $this->circle(['turns' => '2']);
        $this->mark($circle, 1);
        $this->get(self::URL)->assertSeeText('bugünkü fiyatla yaklaşık ₺10.000,00');
        $this->mark($circle, 2);
        $this->get(self::URL)->assertSeeText('8 çeyrek borcun kaldı')->assertSeeText('bugünkü fiyatla yaklaşık ₺81.600,00');
        DB::table('market_rates')->update(['quoted_at' => '2026-12-08 09:00:00', 'fetched_at' => '2026-12-08 09:00:00']);
        $this->get(self::URL)->assertSeeText('son bilinen fiyatla (8 Aralık 2026) yaklaşık ₺81.600,00');
    }

    public function test_changes_touch_only_the_remaining_rounds(): void
    {
        $circle = $this->circle(['turns' => '']);
        $this->get(self::URL)->assertSeeText('Henüz belli değil');
        $this->mark($circle, 1);
        $url = self::URL.'/'.$circle->id;
        // Beşinci dönemin günü ve kişisi elle yazılır.
        $this->put($url.'/donemler/5', ['due_on' => '2027-03-05', 'person' => 'Ayşe'])->assertSessionHasNoErrors();

        $this->put($url, $this->form(['quantity' => '2', 'rounds' => '8', 'turns' => '3']))->assertSessionHasNoErrors()->assertRedirect(self::URL);
        $fresh = $circle->fresh();
        $this->assertSame([8, 10_000, 3], [$fresh->rounds->count(), $fresh->balance(), $fresh->rounds->firstWhere('mine', true)->number]);
        $this->assertSame([140_000, 20_000], [$fresh->amountOf($fresh->rounds[2]), $fresh->amountOf($fresh->rounds[1])]);
        $this->assertSame(['2027-03-05', 'Ayşe'], [$fresh->rounds[4]->due_on->toDateString(), $fresh->rounds[4]->person]);

        // Düzen değişince kalan günler yeniden yazılır, işaretli dönem kalır.
        $this->put($url, $this->form(['rounds' => '8', 'turns' => '3', 'frequency' => 'weekly', 'starts_on' => '2026-11-02']))->assertSessionHasNoErrors();
        $this->assertSame(['2026-10-31', '2026-11-09', '2026-11-16'], $circle->fresh()->rounds->take(3)->map(fn ($r) => $r->due_on->toDateString())->all());

        $this->mark($circle, 3);
        foreach (['turns' => '4', 'rounds' => '2', 'asset' => 'try'] as $field => $value) {
            $this->put($url, $this->form(['rounds' => '8', 'turns' => $field === 'rounds' ? '' : '3', $field => $value]))->assertSessionHasErrors($field);
        }
        $this->assertSame(['quarter', 8], [$circle->fresh()->asset, $circle->rounds()->count()]);
    }

    #[DataProvider('mistakes')]
    public function test_mistakes_are_rejected(string $field, mixed $value, string $error): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->form([$field => $value]))->assertSessionHasErrors($error);
        $this->assertDatabaseCount('savings_circles', 0);
        $this->assertDatabaseCount('savings_circle_rounds', 0);
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function mistakes(): array
    {
        return [
            'ad yok' => ['name', '', 'name'],
            'yarım çeyrek' => ['quantity', '1,5', 'quantity'],
            'sıfır' => ['quantity', '0', 'quantity'],
            'metin' => ['quantity', 'çok', 'quantity'],
            'dizi' => ['quantity', ['1'], 'quantity'],
            'bilinmeyen varlık' => ['asset', 'btc', 'asset'],
            'varlık dizi' => ['asset', ['try'], 'asset'],
            'tek kişi' => ['rounds', '1', 'rounds'],
            'çok kişi' => ['rounds', '61', 'rounds'],
            'bütün hisseler' => ['shares', '10', 'shares'],
            'sıra yok' => ['turns', '11', 'turns'],
            'sıfırıncı sıra' => ['turns', '0', 'turns'],
            'fazla sıra' => ['turns', '3, 4', 'turns'],
            'sıra metin' => ['turns', 'dört', 'turns'],
            'sıra dizi' => ['turns', ['4'], 'turns'],
            'sıklık' => ['frequency', 'daily', 'frequency'],
            'tarih' => ['starts_on', '31.10.2026', 'starts_on'],
        ];
    }

    public function test_limit_double_submit_and_deletion(): void
    {
        $form = $this->form();
        $this->actingAs($this->user)->post(self::URL, $form);
        $this->post(self::URL, $form);
        $this->assertDatabaseCount('savings_circles', 1);
        $circle = SavingsCircle::sole();
        for ($i = 1; $i < SavingsCircle::MAX_PER_USER; $i++) {
            SavingsCircle::create(['user_id' => $this->user->id, 'name' => 'G', 'asset' => 'try', 'quantity' => 1, 'frequency' => 'weekly', 'starts_on' => '2026-12-01']);
        }
        $this->post(self::URL, $this->form())->assertSessionHasErrors('name');
        // Sınırdaki kullanıcı düzeltebilir.
        $this->put(self::URL.'/'.$circle->id, $this->form(['name' => 'Yeni ad']))->assertSessionHasNoErrors();

        $this->delete(self::URL.'/'.$circle->id)->assertOk();
        $this->assertModelExists($circle);
        $this->delete(self::URL.'/'.$circle->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->assertDatabaseCount('savings_circle_rounds', 0);
    }

    public function test_someone_elses_circle_is_not_found(): void
    {
        $other = User::factory()->create();
        $circle = app(SavingsCircles::class)->save($other->id, ['name' => 'Onların günü', 'asset' => 'try', 'quantity' => 10_000, 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => '2026-10-01'], 3, []);
        $url = self::URL.'/'.$circle->id;
        $this->actingAs($this->user);
        $this->put($url, $this->form())->assertNotFound();
        $this->put($url.'/gecmis')->assertNotFound();
        $this->put($url.'/donemler/1', ['due_on' => '2026-12-12'])->assertNotFound();
        $this->put($url.'/donemler/1/isaret', ['done' => '1'])->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->delete($url, ['_confirmed' => '1'])->assertNotFound();
        $this->get(self::URL.'?duzenle='.$circle->id.'&donem='.$circle->rounds()->value('id'))->assertOk()->assertDontSeeText('Onların günü');
        $this->assertSame(0, $circle->rounds()->whereNotNull('done_on')->count());

        $own = $this->circle();
        $this->put(self::URL.'/'.$own->id.'/donemler/11/isaret', ['done' => '1'])->assertNotFound();
        $this->post('/logout');
        $this->get(self::URL)->assertRedirect('/login');
    }

    public function test_edit_forms_open_and_private_mode_hides_amounts_and_names(): void
    {
        $circle = $this->circle(['asset' => 'try', 'quantity' => '5.000']);
        $round = $circle->rounds[2];
        $round->update(['person' => 'Ayşe']);
        $this->mark($circle, 1);
        $this->get(self::URL)->assertSeeText('Ayşe için ₺5.000,00 vereceksin');
        $this->get(self::URL.'?duzenle='.$circle->id)->assertOk()->assertSee('value="5000"', false)->assertSee('value="4"', false);
        $this->get(self::URL.'?donem='.$round->id)->assertOk()->assertSeeText('Komşular, 3. dönem')->assertSee('value="Ayşe"', false);

        $this->withCookie('privacy', 'on');
        $this->get(self::URL.'?donem='.$round->id)->assertOk()->assertDontSee('5.000')->assertDontSee('45.000')->assertDontSee('Ayşe');
        $this->put(self::URL."/{$circle->id}/donemler/3", ['due_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->assertSame('Ayşe', $round->fresh()->person);

        $this->user->forceFill(['locale' => 'en'])->save();
        $this->get(self::URL)->assertOk()->assertSeeText('Savings circles')->assertSeeText('You are owed')->assertSeeText('1 past round is not marked')->assertDontSeeText('circle.');
    }
}
