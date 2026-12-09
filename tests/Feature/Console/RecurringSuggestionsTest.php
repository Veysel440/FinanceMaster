<?php

namespace Tests\Feature\Console;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Planning\RecurringSuggestionScanner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Düzenli ödemeden kural önerisi (ADR 0027). */
class RecurringSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 12:00:00');
        $this->user = User::factory()->create();
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka']);
        $this->bills = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Abonelik']);
    }

    private function pay(string $description, string $amount, string $date, array $overrides = []): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->bills->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => $description,
            'created_at' => now()->subMinutes(10), ...$overrides,
        ]);
    }

    /** İki eski kayıt (imlecin gerisinde) ve imleç kurulumu. */
    private function netflixHistory(): void
    {
        $this->pay('Netflix', '199.99', '2026-01-05');
        $this->pay('Netflix', '199.99', '2026-02-05');
        $this->scan();
    }

    private function scan(): int
    {
        return app(RecurringSuggestionScanner::class)->scan();
    }

    /** @return list<array<string, mixed>> */
    private function notices(?User $user = null): array
    {
        return DB::table('notifications')->where('notifiable_id', ($user ?? $this->user)->id)->orderBy('created_at')
            ->pluck('data')->map(fn ($d) => json_decode($d, true))->all();
    }

    private function key(): string
    {
        return $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->json('data.0.key');
    }

    public function test_new_occurrence_that_completes_a_series_is_suggested_once(): void
    {
        $this->netflixHistory();
        $this->assertSame(0, $this->scan());   // iki kayıt seri değil

        $this->pay('NETFLIX', '199.99', '2026-03-05');
        $this->assertSame(1, $this->scan());
        $this->assertSame(0, $this->scan());
        // Seriye yeni kayıt gelse de ikinci kez bildirilmez.
        $this->travelTo('2026-04-06 12:00:00');
        $this->pay('Netflix', '199.99', '2026-04-05');
        $this->assertSame(0, $this->scan());

        $notices = $this->notices();
        $this->assertCount(1, $notices);
        $this->assertSame('Düzenli işlem bulundu', $notices[0]['title']);
        $this->assertSame('“NETFLIX” için her ay 199,99 TRY ödüyorsun. Tekrarlayan işlem olarak ekleyelim mi?', $notices[0]['body']);
        $this->assertSame('/recurring#oneriler', $notices[0]['url']);
        $this->assertSame([$this->key()], $notices[0]['suggestion_keys']);
    }

    public function test_only_series_touched_by_new_rows_are_suggested(): void
    {
        // Eski ve düzenli, ama yeni kaydı yok: bildirim üretmez (geçmiş, ilk çalışmada sessiz).
        foreach (['2026-01-10', '2026-02-10', '2026-03-10'] as $d) {
            $this->pay('Spotify', '59.99', $d);
        }
        $this->netflixHistory();
        $this->pay('Netflix', '199.99', '2026-03-05');
        $this->pay('Kahve', '95', '2026-03-19');   // seri değil

        $this->assertSame(1, $this->scan());
        $this->assertSame(['“Netflix” için her ay 199,99 TRY ödüyorsun. Tekrarlayan işlem olarak ekleyelim mi?'],
            array_column($this->notices(), 'body'));
        // Sayfadaki öneriler ise hepsini gösterir.
        $this->assertCount(2, $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->json('data'));
    }

    public function test_several_series_go_in_one_notification_with_income_and_varying_amounts(): void
    {
        $salary = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş']);
        foreach (['2026-01-01', '2026-02-01'] as $d) {
            $this->pay('Maaş', '45000', $d, ['type' => 'income', 'category_id' => $salary->id]);
            $this->pay("Elektrik\u{202E} faturası\n", (string) (800 + (int) substr($d, 6, 1) * 150), $d);
        }
        $this->scan();
        $this->pay('Maaş', '45000', '2026-03-01', ['type' => 'income', 'category_id' => $salary->id]);
        $this->pay("Elektrik\u{202E} faturası\n", '1300', '2026-03-01');

        $this->assertSame(2, $this->scan());
        $notices = $this->notices();
        $this->assertCount(1, $notices);
        // Giderler önce; değişen tutar "yaklaşık"; yön ve kontrol karakterleri atılır.
        $this->assertSame('2 düzenli işlem bulundu. İlki: “Elektrik faturası” için her ay yaklaşık 1.100,00 TRY ödüyorsun. Tekrarlayan işlem olarak eklemek için önerilere bak.', $notices[0]['body']);
        $this->assertCount(2, $notices[0]['suggestion_keys']);
    }

    public function test_users_and_settings_are_respected(): void
    {
        $other = User::factory()->create();
        $otherBank = Account::factory()->create(['user_id' => $other->id]);
        $otherCat = Category::factory()->create(['user_id' => $other->id]);
        $quiet = User::factory()->create(['recurring_suggestions' => false]);
        $demo = User::factory()->create(['is_demo' => true]);
        $leaving = User::factory()->create();
        $leaving->forceFill(['deletion_scheduled_at' => now()->addDays(7)])->save();
        $series = function (User $u, ?Account $a = null, ?Category $c = null) {
            $a ??= Account::factory()->create(['user_id' => $u->id]);
            $c ??= Category::factory()->create(['user_id' => $u->id]);
            foreach (['2026-01-05', '2026-02-05', '2026-03-05'] as $d) {
                Transaction::factory()->create(['user_id' => $u->id, 'account_id' => $a->id, 'category_id' => $c->id, 'type' => 'expense',
                    'amount' => '100', 'date' => $d, 'description' => 'Spor salonu', 'created_at' => now()->subMinutes(10)]);
            }
        };
        $this->scan();   // imleç kurulur
        $series($other, $otherBank, $otherCat);
        $series($quiet);
        $series($demo);
        $series($leaving);
        $series($this->user, $this->bank, $this->bills);

        $this->assertSame(2, $this->scan());
        $this->assertCount(1, $this->notices());
        $this->assertCount(1, $this->notices($other));
        foreach ([$quiet, $demo, $leaving] as $u) {
            $this->assertSame([], $this->notices($u));
        }
        $this->assertSame(2, DB::table('recurring_suggestion_notices')->count());
    }

    public function test_fresh_rows_wait_and_planned_rows_never_count(): void
    {
        $this->netflixHistory();
        // Önde oturmuş bir kayıt olsa da taze kayıt (5 dakikadan yeni) bekler.
        $coffee = $this->pay('Kahve', '95', '2026-03-19');
        $this->pay('Netflix', '199.99', '2026-03-05', ['created_at' => now()->subMinute()]);
        $this->assertSame(0, $this->scan());
        $this->assertSame($coffee->id, (int) DB::table('scan_cursors')->where('name', RecurringSuggestionScanner::CURSOR)->value('last_id'));
        $this->travel(10)->minutes();
        $this->assertSame(1, $this->scan());
        // İmleç kaydedilir: sonraki tarama aynı satırları yeniden okumaz.
        $this->assertSame(Transaction::max('id'), (int) DB::table('scan_cursors')->where('name', RecurringSuggestionScanner::CURSOR)->value('last_id'));

        // Kurala bağlı kayıt seriye girmez: kural yazdığı tekrarlar öneri üretmez.
        $rule = RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->bills->id,
            'type' => 'expense', 'amount' => '40', 'description' => 'Bulut', 'frequency' => 'monthly', 'start_date' => '2026-01-07']);
        foreach (['2026-01-07', '2026-02-07', '2026-03-07'] as $d) {
            $this->pay('Bulut depolama', '40', $d, ['recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => $d]);
        }
        $this->assertSame(0, $this->scan());
    }

    public function test_series_taken_by_a_concurrent_scan_is_not_notified_twice(): void
    {
        $this->netflixHistory();
        $this->pay('Spotify', '59.99', '2026-01-10');
        $this->pay('Spotify', '59.99', '2026-02-10');
        $this->scan();
        $this->pay('Netflix', '199.99', '2026-03-05');
        $this->pay('Spotify', '59.99', '2026-03-10');
        $keys = collect($this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->json('data'))->pluck('key', 'description');

        // Başka bir tarama, bu tarama "önceden bildirilmiş mi" diye baktıktan hemen sonra Netflix'i alır.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $keys) {
            if (! $raced && str_starts_with($query->sql, 'select `user_id`, `series_key` from `recurring_suggestion_notices`')) {
                $raced = true;
                DB::table('recurring_suggestion_notices')->insert(['user_id' => $this->user->id, 'series_key' => $keys['Netflix'], 'notified_at' => now(), 'created_at' => now()]);
            }
        });

        $this->assertSame(1, $this->scan());
        $this->assertTrue($raced);
        $notices = $this->notices();
        $this->assertCount(1, $notices);
        $this->assertSame([$keys['Spotify']], $notices[0]['suggestion_keys']);
        $this->assertSame(2, DB::table('recurring_suggestion_notices')->count());
    }

    public function test_accept_creates_the_rule_in_one_click(): void
    {
        $this->netflixHistory();
        $this->pay('Netflix', '199.99', '2026-03-05');
        $key = $this->key();

        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/accept")
            ->assertCreated()
            ->assertJsonPath('data.amount', '199.99')
            ->assertJsonPath('data.frequency', 'monthly')
            ->assertJsonPath('data.start_date', '2026-04-05')
            ->assertJsonPath('data.description', 'Netflix');
        $rule = RecurringRule::sole();
        $this->assertSame([$this->user->id, $this->bank->id, $this->bills->id, 'expense'], [$rule->user_id, $rule->account_id, $rule->category_id, $rule->type]);

        // Artık kural kapsıyor: öneri yok, ikinci tık yeni kural açmaz.
        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->assertJsonCount(0, 'data');
        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/accept")->assertNotFound();
        $this->assertSame(1, RecurringRule::count());
    }

    public function test_keys_are_private_and_validated(): void
    {
        $this->netflixHistory();
        $this->pay('Netflix', '199.99', '2026-03-05');
        $this->postJson('/api/v1/recurring-rules/suggestions/'.str_repeat('a', 16).'/accept')->assertUnauthorized();
        $key = $this->key();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->postJson("/api/v1/recurring-rules/suggestions/{$key}/accept")->assertNotFound();
        $this->actingAs($stranger)->postJson("/api/v1/recurring-rules/suggestions/{$key}/dismiss")->assertNotFound();
        $this->actingAs($this->user)->postJson('/api/v1/recurring-rules/suggestions/'.str_repeat('0', 16).'/accept')->assertNotFound();
        $this->actingAs($this->user)->postJson('/api/v1/recurring-rules/suggestions/ZZZ/dismiss')->assertNotFound();
        $this->assertSame(0, RecurringRule::count());
        $this->assertSame(0, DB::table('recurring_suggestion_notices')->count());
    }

    public function test_accept_and_dismiss_have_their_own_narrow_limits(): void
    {
        $key = str_repeat('a', 16);
        foreach (range(1, 20) as $i) {
            $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/dismiss")->assertNotFound();
        }
        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/dismiss")->assertTooManyRequests();
        // Kabul ayrı sayaçta: gizleme sınırı onu tüketmez.
        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/accept")->assertNotFound();
    }

    public function test_dismissed_series_is_hidden_and_never_notified(): void
    {
        $this->netflixHistory();
        $this->pay('Netflix', '199.99', '2026-03-05');
        $key = $this->key();

        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/dismiss")->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->assertJsonCount(0, 'data');
        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$key}/accept")->assertNotFound();
        $this->assertSame(0, $this->scan());
        $this->assertSame([], $this->notices());

        // Bildirilmiş seri gizlenince kayıt güncellenir.
        $this->pay('Spotify', '59.99', '2026-01-10');
        $this->pay('Spotify', '59.99', '2026-02-10');
        $this->pay('Spotify', '59.99', '2026-03-10');
        $this->assertSame(1, $this->scan());
        $spotify = $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->json('data.0.key');
        $this->actingAs($this->user)->postJson("/api/v1/recurring-rules/suggestions/{$spotify}/dismiss")->assertOk();
        $this->assertSame(2, DB::table('recurring_suggestion_notices')->whereNotNull('dismissed_at')->count());
        $this->assertSame(1, DB::table('recurring_suggestion_notices')->whereNotNull('notified_at')->count());
    }

    public function test_setting_schedule_and_retention(): void
    {
        $this->user->refresh();   // varsayılan sütun değeri (açık)
        $this->actingAs($this->user)->getJson('/api/v1/profile')->assertJsonPath('data.recurring_suggestions', true);
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['recurring_suggestions' => 'evet'])->assertJsonValidationErrors('recurring_suggestions');
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'recurring_suggestions' => false])->assertOk();
        $this->assertFalse($this->user->refresh()->recurring_suggestions);
        $this->actingAs($this->user)->getJson('/api/v1/settings')->assertJsonPath('data.recurring_suggestions', false);

        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_ends_with((string) $e->command, ' finance:suggest-recurring'));
        $this->assertCount(1, $events);
        $this->assertSame('0 9 * * *', $events->first()->expression);
        $this->assertSame('Europe/Istanbul', (string) $events->first()->timezone);

        $row = fn (string $key, ?string $dismissed, string $at) => ['user_id' => $this->user->id, 'series_key' => $key,
            'notified_at' => $at, 'dismissed_at' => $dismissed, 'created_at' => $at];
        DB::table('recurring_suggestion_notices')->insert([
            $row(str_repeat('a', 16), null, now()->subDays(366)->toDateTimeString()),
            $row(str_repeat('b', 16), now()->subDays(366)->toDateTimeString(), now()->subDays(366)->toDateTimeString()),
            $row(str_repeat('c', 16), null, now()->subDays(300)->toDateTimeString()),
        ]);
        $this->artisan('finance:prune')->assertSuccessful();
        $this->assertSame([str_repeat('b', 16), str_repeat('c', 16)], DB::table('recurring_suggestion_notices')->orderBy('series_key')->pluck('series_key')->all());
    }
}
