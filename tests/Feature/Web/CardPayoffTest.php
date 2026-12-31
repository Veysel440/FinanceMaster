<?php

namespace Tests\Feature\Web;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Cards\CardPayoff;
use App\Services\Cards\TrackedPayoff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Borçtan çıkış planı (ADR 0084): ekstre ayları, asgari, yetki, oturum ve gizlilik. */
class CardPayoffTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/cards/borc-plani';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Kesim ayın 5'i, son ödeme 15'i. @param  array<string, mixed>  $overrides */
    private function card(array $overrides = []): Account
    {
        return Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Ana kart', 'type' => 'credit_card', 'currency' => 'TRY',
            'statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => '50000', 'opening_balance' => '0', ...$overrides,
        ]);
    }

    private function spend(Account $card, string $amount, string $day): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $card->id, 'type' => 'expense', 'amount' => $amount, 'date' => $day,
            'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $method, array $data = []): TestResponse
    {
        $this->actingAs($this->user)->from(self::URL);

        return $method === 'GET' ? $this->get(self::URL) : $this->post(self::URL, $data);
    }

    /** @return array<string, mixed> */
    private function cards(): array
    {
        return app(CardPayoff::class)->cards($this->user->id, CarbonImmutable::today());
    }

    public function test_statements_fall_in_their_own_month_and_add_up_to_the_debt(): void
    {
        $card = $this->card();
        $this->spend($card, '3000', '2026-12-20');
        $this->spend($card, '700', '2027-01-08');
        // İlk taksit bugün açık döneme düşer, kalanı sonraki üç ekstreye.
        app(SaveInstallmentPlan::class)->create($this->user->id, [
            'account_id' => $card->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'amount' => '1200', 'installment_count' => 4, 'purchase_date' => '2027-01-10',
        ]);

        $data = $this->cards();

        $this->assertSame('2027-01', $data['start']->format('Y-m'));
        $this->assertSame([0 => 3_000_00, 1 => 1_000_00, 2 => 300_00, 3 => 300_00, 4 => 300_00], $data['cards'][0]['statements']);
        $this->assertSame([4_900_00, array_sum($data['cards'][0]['statements'])], [$data['cards'][0]['debt'] + $data['cards'][0]['pending'], 4_900_00]);
        $this->assertSame([0], [$data['cards'][0]['accrued']]);
    }

    /** Aralık ekstresi (15 Aralık) ödenmedi: sıradaki ödemeye eklenir ve o güne kadar faiz işler. */
    public function test_overdue_debt_joins_the_next_payment_with_interest(): void
    {
        $card = $this->card();
        $this->spend($card, '10000', '2026-11-20');

        $data = $this->cards();
        $this->assertSame([[0 => 10_000_00], 10_000_00], [$data['cards'][0]['statements'], $data['cards'][0]['accrued']]);

        // 10.000 × %3,08 × 1,30 = 400,40.
        $result = app(CardPayoff::class)->run($data['cards'], 20_000_00, []);
        $this->assertSame([1, 400_40], [$result['plans']['rate']['months'], $result['plans']['rate']['interest']]);
        $this->assertSame([$card->id => 10_400_40], $result['plans']['rate']['first']);
    }

    /** Açılış borcunun vadesi bilinmez: gecikmiş sayılmaz, faiz ilk ödemeden sonra başlar. */
    public function test_opening_debt_is_not_called_late(): void
    {
        $this->card(['opening_balance' => '-10000']);
        $this->card(['name' => 'Kesim günü yok', 'opening_balance' => '-500', 'statement_day' => null, 'payment_due_days' => null]);

        $cards = $this->cards()['cards'];
        $this->assertSame([[[0 => 10_000_00], 0], [[0 => 500_00], 0]], array_map(fn ($c) => [$c['statements'], $c['accrued']], $cards));
    }

    public function test_the_trial_stays_out_of_the_url_and_the_database(): void
    {
        $this->send('GET')->assertRedirect('/cards');
        $card = $this->card(['opening_balance' => '-10000']);
        $this->actingAs($this->user)->get('/cards')->assertOk()->assertSee('cards/borc-plani');
        $this->send('GET')->assertOk()->assertSee('Bir tutar yaz');

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            $writes += (int) preg_match('/^(insert|update|delete)(?!.*\b(sessions|cache|cache_locks)\b)/is', $query->sql);
        });
        $this->send('POST', ['monthly' => '6.000,00', "rate_{$card->id}" => ''])->assertRedirect(self::URL)->assertSessionHasNoErrors();
        $this->assertSame(0, $writes);

        $this->send('GET')->assertOk()->assertSee('Şubat 2027 ayında biter')->assertSee('₺160,16')->assertSee('Yalnızca asgariyi ödersen')->assertDontSee('Önce en küçük borç');
        $this->send('POST', ['monthly' => '6000', "rate_{$card->id}" => '2,00']);
        $this->send('GET')->assertOk()->assertSee('₺104,00');
        $this->send('POST', ['monthly' => '10000']);
        $this->send('GET')->assertOk()->assertSee('Ocak 2027 ayında biter')->assertSee('faiz işlemez');
    }

    public function test_an_amount_below_the_minimum_shows_what_is_needed(): void
    {
        $this->card(['opening_balance' => '-40000']);
        $this->send('POST', ['monthly' => '5000'])->assertSessionHasNoErrors();

        $this->send('GET')->assertOk()->assertSee('Bu tutar asgari ödemelere yetmiyor')->assertSee('₺8.000,00');
    }

    /** Yapılandırma: borç ve bekleyen taksitler, başvurunun son gününe kadar. */
    public function test_restructuring_is_compared_until_the_last_day(): void
    {
        $this->card(['opening_balance' => '-100000', 'credit_limit' => '90000']);
        $this->send('POST', ['monthly' => '7000']);

        // 20.000 TL'lik asgariye yetmez; 7.000 TL'ye 24, 36 ve 48 ay sığar.
        $html = (string) $this->send('GET')->assertOk()->assertSee('yetmiyor')->assertSee('Borcu yapılandırırsan')->assertSee('₺10.545,47')->assertSee('₺4.578,55')->assertSee('17 Mart 2027')
            ->assertDontSee('Kart kart göster')->getContent();
        $this->assertSame(3, substr_count($html, 'Tutarına sığar'));

        CarbonImmutable::setTestNow('2027-03-17 20:00:00');
        $this->travelTo('2027-03-17 20:00:00');
        $this->send('GET')->assertOk()->assertSee('Borcu yapılandırırsan');
        CarbonImmutable::setTestNow('2027-03-18 10:00:00');
        $this->travelTo('2027-03-18 10:00:00');
        $this->send('GET')->assertOk()->assertSee('yetmiyor')->assertDontSee('Borcu yapılandırırsan');
    }

    public function test_restructuring_covers_pending_installments_and_each_card(): void
    {
        $card = $this->card();
        app(SaveInstallmentPlan::class)->create($this->user->id, [
            'account_id' => $card->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'amount' => '1200', 'installment_count' => 4, 'purchase_date' => '2027-01-10',
        ]);
        $this->card(['name' => 'İkinci kart', 'opening_balance' => '-98800']);

        $payoff = app(CardPayoff::class);
        $this->assertSame(10_545_47, $payoff->restructured($this->cards()['cards'], CarbonImmutable::today())[12]->installment);
        $this->send('POST', ['monthly' => '50000']);
        $this->send('GET')->assertOk()->assertSee('Kart kart göster')->assertSee('Bölünecek borç ₺100.000,00');
    }

    public function test_two_cards_show_both_orders(): void
    {
        $this->card(['name' => 'Büyük borç', 'opening_balance' => '-45000']);
        $this->card(['name' => 'Küçük borç', 'opening_balance' => '-9000']);
        $this->send('POST', ['monthly' => '15000']);

        $this->send('GET')->assertOk()->assertSee('Önce en yüksek faizli kart')->assertSee('Önce en küçük borç')->assertSee('En az faiz')->assertSee('Ocak ödemesi');

        // Hepsi ilk ay ödeniyorsa sıranın önemi yoktur: tek plan.
        $this->send('POST', ['monthly' => '60000']);
        $this->send('GET')->assertOk()->assertSee('Ayda ₺60.000,00 ödersen')->assertSee('Ocak ödemesi')->assertDontSee('Önce en küçük borç');
    }

    public function test_bad_input_is_refused(): void
    {
        $card = $this->card(['opening_balance' => '-10000']);
        foreach ([[], ['monthly' => '0'], ['monthly' => '-5'], ['monthly' => 'abc'], ['monthly' => ['1']]] as $data) {
            $this->send('POST', $data)->assertSessionHasErrors('monthly');
        }
        foreach (['10,01', '-1', '3,085', 'x'] as $rate) {
            $this->send('POST', ['monthly' => '5000', "rate_{$card->id}" => $rate])->assertSessionHasErrors("rate_{$card->id}");
        }
        $this->send('GET')->assertOk();
    }

    public function test_cards_that_cannot_be_worked_out_are_left_out(): void
    {
        $this->card(['name' => 'Dolar kartı', 'currency' => 'USD', 'opening_balance' => '-100']);
        $this->card(['name' => 'Kapalı kart', 'opening_balance' => '-100', 'archived_at' => now()]);
        Account::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Başkasının kartı', 'type' => 'credit_card', 'credit_limit' => '5000', 'opening_balance' => '-100']);
        $this->send('GET')->assertRedirect('/cards');

        $this->card(['name' => 'Limitsiz kart', 'credit_limit' => null, 'opening_balance' => '-100']);
        $this->send('GET')->assertOk()->assertSee('Limitsiz kart')->assertSee('Limiti girilmemiş')
            ->assertDontSee('Dolar kartı')->assertDontSee('Kapalı kart')->assertDontSee('Başkasının kartı')->assertDontSee('name="monthly"', false);
    }

    public function test_privacy_mode_hides_the_amounts(): void
    {
        $this->card(['opening_balance' => '-12345.67']);
        $this->send('POST', ['monthly' => '6789']);
        $this->actingAs($this->user)->withCookie('privacy', 'on');

        $html = $this->send('GET')->assertOk()->getContent();
        $this->assertStringNotContainsString('12.345,67', $html);
        $this->assertStringNotContainsString('6.789', $html);
        // Örnek oran da borcun büyüklüğünü ele verirdi.
        $this->assertStringNotContainsString('placeholder="3,', $html);
    }

    public function test_english_page(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->card(['opening_balance' => '-10000']);
        $this->send('POST', ['monthly' => '6000']);

        $this->send('GET')->assertOk()->assertSee('Debt-free plan')->assertSee('Ends in February 2027')->assertSee('3.08%');
    }

    private function pay(Account $card, int $minor, string $day): void
    {
        $bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '1000000']);
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $bank->id, 'to_account_id' => $card->id, 'currency' => 'TRY', 'amount_minor' => $minor, 'date' => $day]);
    }

    /** @return array<string, mixed>|null */
    private function tracked(string $day): ?array
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');

        return app(TrackedPayoff::class)->for($this->user->id, CarbonImmutable::today());
    }

    public function test_a_tracked_plan_is_compared_with_the_real_debt(): void
    {
        $card = $this->card();
        $this->spend($card, '40000', '2026-12-20');
        $this->send('POST', ['monthly' => '20000']);
        $this->actingAs($this->user)->post(self::URL.'/izle', ['order' => 'rate'])->assertRedirect(route('cards.payoff'))->assertSessionHas('status');
        $this->get(self::URL)->assertOk()->assertSee('İzlediğin plan')->assertSee('Başladı')->assertSee('Mart 2027')->assertSee('Ocak ödemesi');

        // Ocak ödemesinin yarısı, sonra tamamı: kalan istenir, yapılan ödeme ikinci kez istenmez.
        $this->pay($card, 5_000_00, '2027-01-11');
        $this->assertSame([15_000_00, '2027-01'], [$this->tracked('2027-01-11')['next'][0]['amount'], $this->tracked('2027-01-11')['next_month']->format('Y-m')]);
        $this->pay($card, 15_000_00, '2027-01-12');
        $paid = $this->tracked('2027-01-12');
        $this->assertSame(['started', 20_000_00, 20_000_00, '2027-02'], [$paid['status'], $paid['owed'], $paid['next'][0]['amount'], $paid['next_month']->format('Y-m')]);
        $this->assertSame($paid['planned_end']->format('Y-m'), $paid['current_end']?->format('Y-m'));

        // Ocak bitti: ödenen plan yolunda; karta yeni harcama farkı açar.
        $this->assertSame(['on_track', 20_000_00, 0], [$this->tracked('2027-02-01')['status'], $this->tracked('2027-02-01')['expected'], $this->tracked('2027-02-01')['behind']]);
        $this->spend($card, '100', '2027-02-01');
        $this->assertSame('on_track', $this->tracked('2027-02-01')['status']);
        $this->spend($card, '3000', '2027-02-01');
        $late = $this->tracked('2027-02-01');
        $this->assertSame(['behind', 3_100_00], [$late['status'], $late['behind']]);
        $this->get(self::URL)->assertOk()->assertSee('Geridesin')->assertSee('3.100,00');
        $this->get('/cards')->assertOk()->assertSee(route('cards.payoff'));

        $this->pay($card, 23_100_00, '2027-02-02');
        $this->assertSame(['done', [], null], [$this->tracked('2027-02-02')['status'], $this->tracked('2027-02-02')['next'], $this->tracked('2027-02-02')['current_end']]);
        // Borç bitince de sayfa açılır ve plan bırakılabilir.
        $this->get('/cards')->assertOk()->assertSee(route('cards.payoff'));
        $this->get(self::URL)->assertOk()->assertSee('Borç bitti');
        $this->delete(self::URL.'/izle')->assertRedirect(route('cards.index'));
        $this->assertDatabaseCount('card_payoff_plans', 0);
    }

    public function test_only_a_plan_that_works_can_be_tracked(): void
    {
        $this->card(['opening_balance' => '-40000']);
        $this->actingAs($this->user)->post(self::URL.'/izle', ['order' => 'rate'])->assertSessionHasErrors('form');
        $this->send('POST', ['monthly' => '1000']);
        $this->post(self::URL.'/izle', ['order' => 'rate'])->assertSessionHasErrors('form');
        $this->post(self::URL.'/izle', ['order' => 'x'])->assertSessionHasErrors('order');
        $this->assertDatabaseCount('card_payoff_plans', 0);

        // Yeni plan eskisinin yerine geçer; başkasınınki görünmez ve silinmez.
        foreach (['20000', '30000'] as $monthly) {
            $this->send('POST', ['monthly' => $monthly]);
            $this->post(self::URL.'/izle', ['order' => 'rate'])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('card_payoff_plans', ['user_id' => $this->user->id, 'monthly_minor' => 30_000_00]);
        $this->assertDatabaseCount('card_payoff_plans', 1);
        $other = User::factory()->create();
        $this->assertNull(app(TrackedPayoff::class)->for($other->id, CarbonImmutable::today()));
        $this->actingAs($other)->delete(self::URL.'/izle')->assertRedirect();
        $this->assertDatabaseCount('card_payoff_plans', 1);
    }
}
