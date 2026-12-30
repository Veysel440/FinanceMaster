<?php

namespace Tests\Feature;

use App\Domain\Expense\ExpenseClass;
use App\Domain\Insight\InsightType;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\FinancialInsight;
use App\Models\Goal;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Insights\FinancialInsights;
use App\Services\Insights\InsightFinder;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/** Finansal içgörüler (ADR 0062): kurallar, tekillik, kullanıcının seçimleri, sayfa ve API. */
class FinancialInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $food;

    private Category $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-07-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '500000']);
        $this->food = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Restoran']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        app(ExpenseClasses::class)->save($this->user->id, [$this->food->id => ExpenseClass::OptionalVariable->value, $this->rent->id => ExpenseClass::MandatoryFixed->value]);
    }

    private function move(string $type, string $amount, string $date, ?Category $category = null, ?Account $account = null): Transaction
    {
        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => ($account ?? $this->bank)->id, 'category_id' => ($category ?? $this->food)->id, 'type' => $type, 'amount' => $amount, 'currency' => 'TRY', 'date' => $date, 'description' => 'k'.$date.$amount]);
    }

    /** @param  array<string, array{0: string, 1: string, 2: string}>  $months  ay => [gelir, restoran, kira] */
    private function months(array $months): void
    {
        foreach ($months as $month => [$income, $food, $rent]) {
            $this->move('income', $income, $month.'-01', $this->rent);
            $this->move('expense', $food, $month.'-12');
            $this->move('expense', $rent, $month.'-03', $this->rent);
        }
    }

    /** @return array<string, array<string, mixed>> tür => ilk içgörü */
    private function found(): array
    {
        $out = [];
        foreach (app(InsightFinder::class)->find($this->user->id, 'TRY', BusinessDate::today()) as $f) {
            $out[$f['type']->value] ??= $f;
        }

        return $out;
    }

    private function refresh(): void
    {
        app(FinancialInsights::class)->refresh($this->user->fresh());
    }

    public function test_no_comparison_without_enough_history(): void
    {
        $this->months(['2026-05' => ['50000', '1000', '10000'], '2026-06' => ['50000', '20000', '10000']]);
        $this->assertSame([], array_diff(array_keys($this->found()), ['saving_opportunity']));
        $this->assertArrayNotHasKey('category_increase', $this->found());
        $this->assertSame([], app(InsightFinder::class)->find(User::factory()->create()->id, 'TRY', BusinessDate::today()));
    }

    public function test_category_increase_and_the_saving_example(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '4000', '10000']]);
        $f = $this->found();
        $this->assertArrayNotHasKey('category_increase', $f);
        // İstenen örnek: ortalama 4.000, %15 az → ayda 600, yılda 7.200.
        $this->assertSame([60000, 720000, 'info', '2026-Q2'], [$f['saving_opportunity']['amount_minor'], $f['saving_opportunity']['data']['yearly'], $f['saving_opportunity']['severity'], $f['saving_opportunity']['period']]);

        $this->move('expense', '3000', '2026-06-20');
        $f = $this->found();
        $this->assertSame([300000, (string) $this->food->id, 75], [$f['category_increase']['amount_minor'], $f['category_increase']['subject'], $f['category_increase']['data']['percent']]);
        // Artışın tamamı tek kategoriden: genel isteğe bağlı içgörüsü tekrar etmez.
        $this->assertArrayNotHasKey('optional_increase', $f);
    }

    public function test_income_drop_replaces_the_savings_rate_notice(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['30000', '4000', '10000']]);
        $f = $this->found();
        $this->assertSame([-2000000, 40], [$f['income_drop']['amount_minor'], $f['income_drop']['data']['percent']]);
        $this->assertArrayNotHasKey('savings_rate', $f);
        Transaction::where('type', 'income')->where('date', '2026-06-01')->update(['amount_minor' => 5000000]);
        $this->move('expense', '10000', '2026-06-03', $this->rent);
        $f = $this->found();
        $this->assertArrayNotHasKey('income_drop', $f);
        $this->assertSame([52, 72], [$f['savings_rate']['data']['percent'], $f['savings_rate']['data']['before_percent']]);
        // Zorunlu pay: 20.000/24.000 = %83, önce 10.000/14.000 = %71.
        $this->assertSame([83, 71, 1000000], [$f['mandatory_ratio']['data']['percent'], $f['mandatory_ratio']['data']['before_percent'], $f['mandatory_ratio']['amount_minor']]);
    }

    public function test_irregular_income_gives_no_income_notice(): void
    {
        $this->months(['2026-03' => ['60000', '4000', '10000'], '2026-04' => ['10000', '4000', '10000'], '2026-05' => ['60000', '4000', '10000'], '2026-06' => ['10000', '4000', '10000']]);
        $this->assertSame([], array_intersect(['income_drop', 'savings_rate'], array_keys($this->found())));
    }

    public function test_budget_goal_fund_and_cash_notices(): void
    {
        Budget::create(['user_id' => $this->user->id, 'category_id' => $this->food->id, 'month' => '2026-07-01', 'amount' => '3000']);
        $this->move('expense', '2000', '2026-07-05');
        $f = $this->found()['budget_fast'];
        // 2.000 × 31 / 10 = 6.200; sınır 3.000.
        $this->assertSame([320000, false, (string) $this->food->id], [$f['amount_minor'], $f['data']['exceeded'], $f['subject']]);
        $this->move('expense', '1500', '2026-07-06');
        $f = $this->found()['budget_fast'];
        // 3.500 harcandı, sınır 3.000: fark tahmin değil, gerçekleşendir.
        $this->assertSame([true, 'medium', 50000], [$f['data']['exceeded'], $f['severity'], $f['amount_minor']]);

        $goal = Goal::create(['user_id' => $this->user->id, 'title' => 'Tatil', 'target_amount' => '12000', 'currency' => 'TRY', 'start_date' => '2026-04-01', 'end_date' => '2026-12-31']);
        $this->assertArrayNotHasKey('goal_at_risk', $this->found());
        $goal->forceFill(['created_at' => '2026-04-01'])->saveQuietly();
        $this->assertSame((string) $goal->id, $this->found()['goal_at_risk']['subject']);

        $savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings', 'opening_balance' => '20000']);
        $this->assertArrayNotHasKey('fund_shrinking', $this->found());
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $savings->id, 'to_account_id' => $this->bank->id, 'currency' => 'TRY', 'amount_minor' => 500000, 'date' => '2026-07-01']);
        $f = $this->found()['fund_shrinking'];
        $this->assertSame([-500000, 25, 1500000], [$f['amount_minor'], $f['data']['percent'], $f['data']['amount']]);

        // Eksiye düşen fon hesabı sıfır sayılır, önceki tutar da hesap hesap bulunur: 20.000 + 6.000 → 15.000.
        $overdrawn = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings', 'opening_balance' => '6000']);
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $overdrawn->id, 'to_account_id' => $this->bank->id, 'currency' => 'TRY', 'amount_minor' => 1400000, 'date' => '2026-07-01']);
        $f = $this->found()['fund_shrinking'];
        $this->assertSame([-1100000, 42, 1500000, 2600000], [$f['amount_minor'], $f['data']['percent'], $f['data']['amount'], $f['data']['average']]);

        $this->assertArrayNotHasKey('cash_shortfall', $this->found());
        RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->rent->id, 'type' => 'expense', 'amount' => '900000', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-07-20']);
        $f = $this->found()['cash_shortfall'];
        $this->assertSame(['high', true, '2026-07-20'], [$f['severity'], $f['data']['below_zero'], $f['data']['date']]);
    }

    public function test_refresh_is_deduplicated_and_keeps_the_users_choice(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '7000', '10000']]);
        $this->refresh();
        $this->refresh();
        $row = FinancialInsight::where('type', 'category_increase')->sole();
        app(FinancialInsights::class)->dismiss($row);
        $this->move('expense', '1000', '2026-06-21');
        $this->refresh();
        $row = FinancialInsight::where('type', 'category_increase')->sole();
        $this->assertSame(['dismissed', 400000], [$row->status(), $row->amount_minor]);

        // Koşul kalkınca kapanır, dönerse aynı kayıt açılır.
        Transaction::where('category_id', $this->food->id)->whereBetween('date', ['2026-06-01', '2026-06-30'])->update(['amount_minor' => 1000]);
        $this->refresh();
        $this->assertNotNull($row->fresh()->resolved_at);
        Transaction::where('category_id', $this->food->id)->where('date', '2026-06-12')->update(['amount_minor' => 900000]);
        $this->refresh();
        $this->assertSame([null, 'dismissed'], [$row->fresh()->resolved_at, $row->fresh()->status()]);

        // Yeni dönem yeni içgörüdür.
        $this->travelTo('2026-08-05 10:00:00');
        $this->months(['2026-07' => ['50000', '15000', '10000']]);
        $this->refresh();
        $this->assertSame(['2026-06', '2026-07'], FinancialInsight::where('type', 'category_increase')->orderBy('period')->pluck('period')->all());
    }

    public function test_page_actions_snooze_dismiss_restore_and_preferences(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '7000', '10000']]);
        $this->actingAs($this->user)->get('/insights')->assertOk()->assertSee('Restoran harcaması arttı')->assertSee('₺7.000,00');
        $id = FinancialInsight::where('type', 'category_increase')->value('id');
        $this->post("/insights/{$id}/ertele", ['days' => 3])->assertSessionHasErrors('days');
        $this->post("/insights/{$id}/ertele", ['days' => 7])->assertRedirect();
        $this->get('/insights')->assertDontSee('Restoran harcaması arttı');
        $this->get('/insights?durum=ertelenen')->assertSee('Restoran harcaması arttı')->assertSee('17 Temmuz 2026');
        $this->travelTo('2026-07-17 10:00:00');
        $this->get('/insights')->assertSee('Restoran harcaması arttı');
        $this->post("/insights/{$id}/okundu")->assertRedirect();
        $this->assertSame('read', FinancialInsight::find($id)->status());
        $this->post("/insights/{$id}/gizle")->assertRedirect();
        $this->get('/insights?durum=gizlenen')->assertSee('Restoran harcaması arttı');
        $this->post("/insights/{$id}/geri-al")->assertRedirect();
        $this->get('/insights')->assertSee('Restoran harcaması arttı');
        $this->put('/insights/tercihler', ['shown' => ['income', 'savings']])->assertRedirect();
        $this->get('/insights')->assertDontSee('Restoran harcaması arttı')->assertSee('Restoran için bir tasarruf örneği');
        $this->put('/insights/tercihler', ['shown' => ['bilinmeyen']])->assertSessionHasErrors('shown.0');
        $this->get('/insights?durum[]=x')->assertOk();
    }

    public function test_privacy_mode_hides_amounts_and_english_has_every_text(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '7000', '10000']]);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/insights')->assertOk()->assertSee('•••')->assertDontSee('7.000')->assertDontSee('%75');
        $this->user->update(['locale' => 'en']);
        $this->withCookie('privacy', 'off')->get('/insights')->assertOk()->assertSee('Spending on Restoran went up');
        foreach (InsightType::cases() as $type) {
            foreach (['tr', 'en'] as $locale) {
                foreach (['title', 'body', 'basis', 'action'] as $part) {
                    $this->assertTrue(Lang::hasForLocale("insights.type.{$type->value}.{$part}", $locale), "{$locale} {$type->value}.{$part}");
                }
            }
            $this->assertContains($type->group(), InsightType::GROUPS);
        }
    }

    public function test_api_lists_shows_and_isolates_users(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '7000', '10000']]);
        $this->getJson('/api/v1/insights')->assertUnauthorized();
        $list = $this->actingAs($this->user)->getJson('/api/v1/insights?per_page=1')->assertOk()->assertJsonPath('meta.per_page', 1)->assertJsonCount(1, 'data');
        $id = $list->json('data.0.id');
        $list->assertJsonPath('data.0.type', 'category_increase')->assertJsonPath('data.0.amount', '3000.00')->assertJsonPath('data.0.status', 'new')->assertJsonPath('data.0.action.path', '/reports');
        $this->getJson("/api/v1/insights/{$id}")->assertOk()->assertJsonPath('data.period', '2026-06');
        $this->postJson("/api/v1/insights/{$id}/snooze", ['days' => 30])->assertOk()->assertJsonPath('data.snoozed_until', '2026-08-09');
        $this->postJson("/api/v1/insights/{$id}/snooze", ['days' => 999])->assertUnprocessable();
        $this->postJson("/api/v1/insights/{$id}/dismiss")->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->getJson('/api/v1/insights?status=dismissed')->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/insights?status=yok')->assertUnprocessable();
        $this->postJson("/api/v1/insights/{$id}/restore")->assertJsonPath('data.status', 'new');
        $this->postJson("/api/v1/insights/{$id}/read")->assertJsonPath('data.status', 'read');
        $this->postJson('/api/v1/insights/refresh')->assertNoContent();
        $this->getJson("/api/v1/insights/{$id}")->assertJsonPath('data.status', 'read');
        $this->putJson('/api/v1/insights/preferences', ['muted' => ['spending']])->assertOk()->assertJsonPath('data.muted', ['spending']);
        $this->getJson('/api/v1/insights')->assertJsonPath('meta.muted', ['spending'])->assertJsonMissing(['type' => 'category_increase']);
        $this->putJson('/api/v1/insights/preferences', ['muted' => []])->assertOk()->assertJsonPath('data.muted', []);

        $other = User::factory()->create();
        foreach (['read', 'dismiss', 'snooze', 'restore'] as $action) {
            $this->actingAs($other)->postJson("/api/v1/insights/{$id}/{$action}", ['days' => 7])->assertNotFound();
        }
        $this->getJson("/api/v1/insights/{$id}")->assertNotFound();
        $this->actingAs($other)->post("/insights/{$id}/gizle")->assertNotFound();
        $this->getJson('/api/v1/insights')->assertJsonCount(0, 'data');
    }

    public function test_command_refreshes_active_users_once_a_day(): void
    {
        $this->months(['2026-03' => ['50000', '4000', '10000'], '2026-04' => ['50000', '4000', '10000'], '2026-05' => ['50000', '4000', '10000'], '2026-06' => ['50000', '7000', '10000']]);
        User::factory()->create();
        $this->artisan('finance:refresh-insights')->expectsOutputToContain('0 kullanıcı');
        $this->move('expense', '10', '2026-07-09');
        $this->artisan('finance:refresh-insights')->expectsOutputToContain('1 kullanıcı');
        $this->artisan('finance:refresh-insights')->expectsOutputToContain('0 kullanıcı');
        $this->assertTrue(FinancialInsight::where('user_id', $this->user->id)->exists());
        // Kapanmış eski içgörü temizlenir, açık olan kalır.
        FinancialInsight::where('type', 'category_increase')->update(['resolved_at' => '2025-01-01', 'updated_at' => '2025-01-01']);
        FinancialInsight::where('type', '!=', 'category_increase')->update(['updated_at' => '2025-01-01']);
        $open = FinancialInsight::whereNull('resolved_at')->count();
        $this->artisan('finance:prune')->assertSuccessful();
        $this->assertSame([0, $open], [FinancialInsight::where('type', 'category_increase')->count(), FinancialInsight::count()]);
    }
}
