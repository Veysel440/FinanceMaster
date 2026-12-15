<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\SettingsController;
use App\Models\User;
use App\View\NotificationGroups;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Ayarlar ve bildirimler: fark kaydı, dil çerezi, öbekleme, açık yönlendirme, yetki. */
class SettingsNotificationPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 15:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 3, 'spending_alerts' => true, 'recurring_suggestions' => true, 'inflation_notifications' => false]);
    }

    /** @return array<string, mixed> */
    private function settings(array $override = []): array
    {
        return [...['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => '3', 'spending_alerts' => '1', 'recurring_suggestions' => '1', 'inflation_notifications' => '0'], ...$override];
    }

    private function notify(string $title, string $at, ?string $url = null, bool $read = false, ?User $owner = null): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => ($owner ?? $this->user)->id,
            'data' => json_encode(['title' => $title, 'body' => 'Ayrıntı', 'url' => $url]), 'read_at' => $read ? $at : null,
            'created_at' => $at, 'updated_at' => $at,
        ]);

        return $id;
    }

    // --- Ayarlar ---

    public function test_diff_keeps_only_changed_fields(): void
    {
        $current = ['currency' => 'TRY', 'payment_reminder_days' => 3, 'spending_alerts' => true, 'inflation_notifications' => false];
        $this->assertSame([], SettingsController::diff($current, ['currency' => 'TRY', 'payment_reminder_days' => '3', 'spending_alerts' => '1', 'inflation_notifications' => '0']));
        $this->assertSame(['payment_reminder_days' => 7, 'spending_alerts' => false], SettingsController::diff($current, ['currency' => 'TRY', 'payment_reminder_days' => '7', 'spending_alerts' => '0']));
    }

    public function test_unchanged_form_does_not_write(): void
    {
        $before = $this->user->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->actingAs($this->user)->put('/settings', $this->settings())->assertRedirect(route('settings.edit'))
            ->assertSessionHas('status', __('web.settings.unchanged'));
        $this->assertEquals($before, $this->user->fresh()->updated_at);
    }

    public function test_saves_changes_and_unchecked_boxes(): void
    {
        $this->actingAs($this->user)->put('/settings', $this->settings(['payment_reminder_days' => '7', 'spending_alerts' => '0', 'inflation_notifications' => '1']))
            ->assertSessionHas('status', __('settings.saved'));

        $u = $this->user->fresh();
        $this->assertSame(7, (int) $u->payment_reminder_days);
        $this->assertFalse((bool) $u->spending_alerts);
        $this->assertTrue((bool) $u->inflation_notifications);
    }

    public function test_locale_change_sets_cookie_and_answers_in_new_language(): void
    {
        $this->actingAs($this->user)->put('/settings', $this->settings(['locale' => 'en']))
            ->assertCookie('locale', 'en')
            ->assertSessionHas('status', 'Settings saved.');
        $this->assertSame('en', $this->user->fresh()->locale);
    }

    public function test_invalid_values_and_missing_toggles_are_rejected(): void
    {
        $this->actingAs($this->user)->put('/settings', $this->settings(['currency' => 'BTC', 'payment_reminder_days' => '4', 'locale' => 'de']))
            ->assertSessionHasErrors(['currency', 'payment_reminder_days', 'locale']);
        $form = $this->settings();
        unset($form['spending_alerts']);
        $this->actingAs($this->user)->put('/settings', $form)->assertSessionHasErrors('spending_alerts');
        $this->assertTrue((bool) $this->user->fresh()->spending_alerts);
    }

    public function test_settings_page_renders_current_values(): void
    {
        $this->actingAs($this->user)->get('/settings')->assertOk()
            ->assertSee('<option value="3" selected>', false)
            ->assertSee('name="inflation_notifications" value="0"', false);
    }

    // --- Bildirimler ---

    public function test_groups_by_day(): void
    {
        $at = fn (string $d) => (object) ['created_at' => $d];
        // 10 Aralık 2026 Perşembe: hafta 7'sinde başlar.
        $groups = NotificationGroups::group([$at('2026-12-10 09:00'), $at('2026-12-09 23:59'), $at('2026-12-07 00:00'), $at('2026-12-06 23:59')], CarbonImmutable::parse('2026-12-10 15:00'));

        $this->assertSame(['today', 'yesterday', 'thisWeek', 'older'], array_keys($groups));
        $this->assertSame('2026-12-06 23:59', $groups['older'][0]->created_at);
        // Pazartesi günü "bu hafta" öbeği boş kalır, dönmez.
        $this->assertSame(['older'], array_keys(NotificationGroups::group([$at('2026-12-02 10:00')], CarbonImmutable::parse('2026-12-07'))));
    }

    public function test_page_lists_own_notifications_grouped(): void
    {
        $this->notify('Bütçe uyarısı', '2026-12-10 08:00:00');
        $this->notify('Eski özet', '2026-11-01 08:00:00', null, true);
        $this->notify('Başkasının bildirimi', '2026-12-10 08:00:00', null, false, User::factory()->create());

        $this->actingAs($this->user)->get('/notifications')->assertOk()
            ->assertSeeInOrder([__('web.notifications.groups.today'), 'Bütçe uyarısı', __('web.notifications.groups.older'), 'Eski özet'])
            ->assertSee(__('notifications.unreadNote', ['count' => 1]))
            ->assertDontSee('Başkasının bildirimi');
    }

    public function test_open_marks_read_and_only_follows_internal_paths(): void
    {
        $good = $this->notify('Öneri', '2026-12-10 08:00:00', '/recurring#oneriler');
        $evil = $this->notify('Kötü', '2026-12-10 08:00:00', '//evil.example/phish');
        $other = $this->notify('Başkası', '2026-12-10 08:00:00', '/budgets', false, User::factory()->create());

        $this->actingAs($this->user)->post('/notifications/'.$good.'/ac')->assertRedirect(url('/recurring#oneriler'));
        $this->assertNotNull(DB::table('notifications')->where('id', $good)->value('read_at'));

        $this->actingAs($this->user)->post('/notifications/'.$evil.'/ac')->assertRedirect(route('notifications.index'));

        $this->actingAs($this->user)->post('/notifications/'.$other.'/ac')->assertNotFound();
        $this->actingAs($this->user)->post('/notifications/'.$other.'/okundu')->assertNotFound();
        $this->assertNull(DB::table('notifications')->where('id', $other)->value('read_at'));
        $this->actingAs($this->user)->post('/notifications/not-a-uuid/okundu')->assertClientError();
    }

    public function test_read_all_touches_only_own_notifications(): void
    {
        $this->notify('Bir', '2026-12-10 08:00:00');
        $this->notify('İki', '2026-12-09 08:00:00');
        $theirs = $this->notify('Başkası', '2026-12-10 08:00:00', null, false, User::factory()->create());

        $this->actingAs($this->user)->post('/notifications/okundu')->assertSessionHas('status');
        $this->assertSame(0, $this->user->unreadNotifications()->count());
        $this->assertNull(DB::table('notifications')->where('id', $theirs)->value('read_at'));
    }

    public function test_pagination_and_query_count(): void
    {
        $count = function (string $url): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->notify('İlk', '2026-12-10 08:00:00');
        $few = $count('/notifications');
        for ($i = 0; $i < 24; $i++) {
            $this->notify('Bildirim '.$i, '2026-11-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT).' 08:00:00');
        }
        $this->assertSame($few, $count('/notifications'));

        $this->actingAs($this->user)->get('/notifications?sayfa=2')->assertOk()->assertSee('2 / 2')->assertSee('Bildirim 0')->assertDontSee('Bildirim 23');
        // Aralık dışı sayfa son sayfaya düşer.
        $this->actingAs($this->user)->get('/notifications?sayfa=99')->assertOk()->assertSee('2 / 2');
    }

    public function test_user_text_is_escaped(): void
    {
        $this->notify('<script>alert(1)</script>', '2026-12-10 08:00:00');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->actingAs($this->user)->get('/notifications')->getContent());
    }
}
