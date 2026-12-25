<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Insights\CardUrgency;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Kartlar: aciliyet sırası, limit çubuğu, taksitli alışveriş, yetki. */
class CardPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $card;

    private Category $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->card = $this->makeCard('Ana kart', 15);
        $this->tech = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function makeCard(string $name, ?int $day, ?User $owner = null): Account
    {
        return Account::factory()->create([
            'user_id' => ($owner ?? $this->user)->id, 'name' => $name, 'type' => 'credit_card',
            'statement_day' => $day, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function buy(array $overrides = [], ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/cards')->post('/cards/taksit', [
            '_once' => $token ?? Str::random(40), 'account_id' => $this->card->id, 'category_id' => $this->tech->id,
            'amount' => '1.000', 'installment_count' => '3', 'purchase_date' => '2026-12-10', 'description' => 'Telefon', ...$overrides,
        ]);
    }

    private function spend(Account $card, string $amount, string $date): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $card->id, 'category_id' => $this->tech->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => 'Alışveriş',
        ]);
    }

    // --- Algoritmalar ---

    public function test_segments_always_sum_to_one_hundred(): void
    {
        $this->assertSame(['debt' => 34, 'pending' => 33, 'available' => 33], CardUrgency::segments(1, 1, 3));
        $this->assertSame(['debt' => 20, 'pending' => 10, 'available' => 70], CardUrgency::segments(2000, 1000, 10000));
        // Limit aşıldı: kullanılabilir 0, ölçek borç + taksit.
        $this->assertSame(['debt' => 75, 'pending' => 25, 'available' => 0], CardUrgency::segments(9000, 3000, 10000));
        $this->assertSame(['debt' => 0, 'pending' => 0, 'available' => 100], CardUrgency::segments(0, 0, 0));
        foreach ([[7, 11, 13], [1, 0, 997], [333, 333, 1000]] as [$d, $p, $l]) {
            $this->assertSame(100, array_sum(CardUrgency::segments($d, $p, $l)));
        }
    }

    public function test_rank_puts_late_then_soonest_due_then_largest_debt(): void
    {
        $stmt = fn (int $days, int $left) => ['days_left' => $days, 'remaining_minor' => $left];
        $cards = [
            ['account_id' => 1, 'debt_minor' => 900, 'last_statement' => null],
            ['account_id' => 2, 'debt_minor' => 100, 'last_statement' => $stmt(9, 50)],
            ['account_id' => 3, 'debt_minor' => 100, 'last_statement' => $stmt(-2, 50)],
            ['account_id' => 4, 'debt_minor' => 100, 'last_statement' => $stmt(3, 50)],
            ['account_id' => 5, 'debt_minor' => 5000, 'last_statement' => $stmt(1, 0)],
        ];

        $ranked = CardUrgency::rank($cards);

        $this->assertSame([3, 4, 2, 5, 1], array_column($ranked, 'account_id'));
        $this->assertSame(['late', 'due', 'due', 'calm', 'calm'], array_column($ranked, 'urgency'));
    }

    public function test_rank_puts_debt_left_from_older_periods_before_everything(): void
    {
        $ranked = CardUrgency::rank([
            ['account_id' => 1, 'debt_minor' => 100, 'past_due' => false, 'last_statement' => ['days_left' => -5, 'remaining_minor' => 50]],
            // Son ekstresi ödenmiş görünse de önceki dönemden borcu vardır.
            ['account_id' => 2, 'debt_minor' => 100, 'past_due' => true, 'last_statement' => ['days_left' => 3, 'remaining_minor' => 0]],
            ['account_id' => 3, 'debt_minor' => 900, 'past_due' => true, 'last_statement' => ['days_left' => 3, 'remaining_minor' => 0]],
        ]);

        $this->assertSame([3, 2, 1], array_column($ranked, 'account_id'));
        $this->assertSame(['late', 'late', 'late'], array_column($ranked, 'urgency'));
    }

    // --- Sayfa ---

    public function test_page_shows_statement_and_late_card_first(): void
    {
        $calm = $this->makeCard('Sakin kart', 15);
        // Ana kart: 15 Kasım kesimli ekstrede 300 ₺, son ödeme 25 Kasım geçti → gecikti.
        $this->spend($this->card, '300', '2026-11-01');
        $this->spend($calm, '50', '2026-12-01');

        $html = $this->actingAs($this->user)->get('/cards')->assertOk()
            ->assertSee(__('web.cards.late'))
            ->assertSee('₺300,00')
            ->getContent();
        $this->assertLessThan(strpos($html, 'Sakin kart'), strpos($html, 'Ana kart'));
    }

    public function test_no_cards_shows_empty_state(): void
    {
        $this->card->delete();
        $this->actingAs($this->user)->get('/cards')->assertOk()
            ->assertSee(__('cards.empty.title'))->assertDontSee('name="installment_count"', false);
    }

    // --- Taksitli alışveriş ---

    public function test_installment_purchase_is_created_once(): void
    {
        $token = Str::random(40);
        $this->buy([], $token)->assertSessionHas('status', __('cards.form.created'));
        $this->buy([], $token)->assertSessionHas('status', __('web.forms.alreadySaved'));

        $plan = InstallmentPlan::sole();
        $this->assertSame([100000, 3], [$plan->total->minor, $plan->installment_count]);
        // 1. taksit alışveriş günü yazıldı; artan kuruş ilk taksitte.
        $this->assertSame([33334], Transaction::whereNotNull('installment_plan_id')->pluck('amount_minor')->all());

        $this->actingAs($this->user)->get('/cards')->assertOk()
            ->assertSee('Telefon')->assertSee(__('cards.plan.progress', ['count' => 3, 'posted' => 1]));
    }

    public function test_installment_only_on_own_credit_card(): void
    {
        $bank = Account::factory()->create(['user_id' => $this->user->id]);
        $foreign = $this->makeCard('Yabancı', 15, User::factory()->create());

        $this->buy(['account_id' => $bank->id])->assertSessionHasErrors('account_id');
        $this->buy(['account_id' => $foreign->id])->assertSessionHasErrors('account_id');
        $this->buy(['purchase_date' => '2026-12-11'])->assertSessionHasErrors('purchase_date');
        $this->buy(['installment_count' => '1'])->assertSessionHasErrors('installment_count');
        $this->assertSame(0, InstallmentPlan::count());
    }

    public function test_close_cancel_and_delete(): void
    {
        $this->buy();
        $plan = InstallmentPlan::sole();

        $this->actingAs($this->user)->post('/cards/taksit/'.$plan->id.'/kapat')->assertSessionHas('status', __('cards.toast.close'));
        $this->assertSame(InstallmentPlan::COMPLETED, $plan->fresh()->status);
        $this->assertSame(100000, (int) Transaction::where('installment_plan_id', $plan->id)->sum('amount_minor'));

        // Bitmiş plan iptal edilemez: form hatası, 500 değil.
        $this->actingAs($this->user)->post('/cards/taksit/'.$plan->id.'/iptal')->assertRedirect('/cards')->assertSessionHasErrors('form');

        $this->actingAs($this->user)->delete('/cards/taksit/'.$plan->id)->assertSessionHas('status', __('cards.toast.delete'));
        $this->assertModelMissing($plan);
        $this->assertSame(0, Transaction::whereNotNull('installment_plan_id')->count());
    }

    public function test_cancel_keeps_posted_installments(): void
    {
        $this->buy();
        $plan = InstallmentPlan::sole();

        $this->actingAs($this->user)->post('/cards/taksit/'.$plan->id.'/iptal')->assertSessionHas('status', __('cards.toast.cancel'));
        $this->assertSame(InstallmentPlan::CANCELLED, $plan->fresh()->status);
        $this->assertSame(1, Transaction::where('installment_plan_id', $plan->id)->count());
    }

    // --- Yetki, gizlilik, sorgu ---

    public function test_someone_elses_plan_looks_missing(): void
    {
        $owner = User::factory()->create();
        $theirCard = $this->makeCard('Onların', 15, $owner);
        $cat = Category::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner)->post('/cards/taksit', [
            '_once' => Str::random(40), 'account_id' => $theirCard->id, 'category_id' => $cat->id,
            'amount' => '600', 'installment_count' => '6', 'purchase_date' => '2026-12-10',
        ]);
        $theirs = InstallmentPlan::sole();
        $this->actingAs($this->user);

        $this->post('/cards/taksit/'.$theirs->id.'/kapat')->assertNotFound();
        $this->post('/cards/taksit/'.$theirs->id.'/iptal')->assertNotFound();
        $this->delete('/cards/taksit/'.$theirs->id)->assertNotFound();
        $this->get('/cards')->assertDontSee('Onların');
        $this->assertSame(InstallmentPlan::ACTIVE, $theirs->fresh()->status);
    }

    public function test_privacy_mode_hides_amounts(): void
    {
        $this->spend($this->card, '4321.98', '2026-11-01');
        $this->buy(['amount' => '1.234,56']);
        $this->buy(['amount' => '900', 'installment_count' => '2']);

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/cards')->assertOk()->getContent();
        foreach (['4.321,98', '1.234,56', '411,52'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        // Sütun boyu da tutarı ele vermez: taksit olan bütün aylar eşit çizilir, eksende tutar yazmaz.
        preg_match_all('/grow-up[^>]*height: ([\d.]+)%/s', $html, $heights);
        $this->assertCount(2, $heights[1]);
        $this->assertCount(1, array_unique($heights[1]));
        $this->assertDoesNotMatchRegularExpression('/₺\d/u', $html);
    }

    public function test_user_text_is_escaped(): void
    {
        $this->card->update(['name' => '<script>alert(1)</script>']);
        $this->buy(['description' => '<img src=x>']);

        $html = $this->actingAs($this->user)->get('/cards')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x>', $html);
    }

    public function test_query_count_does_not_grow_with_cards_and_plans(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/cards')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->buy();
        $few = $count();
        for ($i = 0; $i < 4; $i++) {
            $this->card = $this->makeCard('Kart '.$i, 10 + $i);
            $this->buy(['description' => 'Alım '.$i]);
        }

        $this->assertSame($few, $count());
    }
}
