<?php

namespace Tests\Feature\Api;

use App\Jobs\CheckPushReceipts;
use App\Jobs\SendPushNotification;
use App\Models\PushDevice;
use App\Models\User;
use App\Notifications\SpendingAlertNotification;
use App\Services\Push\ExpoPush;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Telefona anlık bildirim (ADR 0083). */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'ExponentPushToken[telefon-Bir_123]';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['push.enabled' => true]);
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00', 'Europe/Istanbul'));
        $this->user = User::factory()->create();
    }

    /** Telefonda oturum açıp bildirimi açar; oturumun belirtecini döndürür. */
    private function phone(?User $user = null, string $token = self::PHONE): string
    {
        $session = ($user ?? $this->user)->createToken('Android')->plainTextToken;
        $this->as($session)->putJson('/api/v1/profile/push-device', ['token' => $token, 'platform' => 'android'])
            ->assertOk()->assertExactJson(['data' => ['available' => true, 'enabled' => true]]);

        return $session;
    }

    private function as(string $session): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($session);
    }

    private function spend(?User $user = null): void
    {
        ($user ?? $this->user)->notify(new SpendingAlertNotification([[
            'transaction_id' => 1, 'category' => 'Elektronik', 'amount_minor' => 1234567, 'typical_minor' => 50000, 'currency' => 'TRY', 'date' => '2026-12-27',
        ]]));
    }

    private function expoAccepts(): void
    {
        Http::fake([
            '*/push/send' => fn (Request $r) => Http::response(['data' => array_map(fn (int $i) => ['status' => 'ok', 'id' => "makbuz-{$i}"], array_keys($r->data()))]),
            '*/push/getReceipts' => Http::response(['data' => []]),
        ]);
    }

    public function test_a_new_notification_reaches_the_phone_without_amounts_or_names(): void
    {
        $this->expoAccepts();
        $this->phone();
        $this->spend();

        $notification = $this->user->notifications()->sole();
        $this->assertStringContainsString('12.345,67', $notification->data['body']);
        Http::assertSent(fn (Request $r) => $r->url() !== config('push.send_url') || $r->data() === [[
            'to' => self::PHONE,
            'title' => 'Olağandışı harcama',
            'body' => 'Ayrıntıyı uygulamada gör.',
            'data' => ['id' => $notification->id, 'url' => '/transactions'],
            'sound' => 'default',
            'channelId' => 'default',
            'ttl' => 86400,
            'collapseId' => $notification->id,
            'tag' => $notification->id,
        ]]);
        foreach (Http::recorded() as [$request]) {
            $this->assertDoesNotMatchRegularExpression('/12\.345|Elektronik|'.preg_quote($this->user->email, '/').'/', $request->body());
        }
        Http::assertSentCount(2);
    }

    public function test_the_text_follows_the_users_language(): void
    {
        $this->expoAccepts();
        $english = User::factory()->create(['locale' => 'en']);
        $this->phone($english);
        $this->spend($english);

        Http::assertSent(fn (Request $r) => ($r->data()[0]['title'] ?? '') === 'Unusual spending' && $r->data()[0]['body'] === 'See the details in the app.');
    }

    /** Başlık kilit ekranında ve aracı hizmetlerde görünür: yeni bir bildirim türü oraya tutar ya da ad yazamaz. */
    public function test_every_in_app_title_is_a_fixed_and_translated_text(): void
    {
        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
        $titles = [];
        foreach (glob(app_path('Notifications/*.php')) ?: [] as $file) {
            $code = (string) file_get_contents($file);
            if (preg_match("/return \[.*'database'.*\];/", $code) !== 1) {
                continue;
            }
            $this->assertSame(1, preg_match("/'title' => (.+?),\n {12}(?:'|\/\/)/s", $code, $m), basename($file));
            $this->assertStringNotContainsString('"', $m[1], basename($file));
            $this->assertDoesNotMatchRegularExpression("/'\s*\.|\.\s*'/", $m[1], basename($file));
            preg_match_all("/'([^']+)'/", $m[1], $found);
            $titles = [...$titles, ...$found[1]];
        }

        $this->assertGreaterThanOrEqual(12, count($titles));
        $this->assertSame([], array_values(array_diff($titles, array_keys($english))));
    }

    public function test_nothing_leaves_the_server_when_push_is_off_or_no_phone_asked_for_it(): void
    {
        Queue::fake();
        $this->spend();
        $this->phone();
        config(['push.enabled' => false]);
        $this->spend();

        Queue::assertNothingPushed();
        $this->assertSame(2, $this->user->notifications()->count());
    }

    public function test_a_closed_server_offers_no_switch(): void
    {
        config(['push.enabled' => false]);
        $session = $this->user->createToken('iPhone')->plainTextToken;

        $this->as($session)->getJson('/api/v1/profile/push-device')->assertOk()->assertExactJson(['data' => ['available' => false, 'enabled' => false]]);
        $this->putJson('/api/v1/profile/push-device', ['token' => self::PHONE, 'platform' => 'ios'])
            ->assertForbidden()->assertJsonPath('message', 'Anlık bildirim bu sunucuda kapalı.');
        $this->assertDatabaseCount('push_devices', 0);
    }

    public function test_the_switch_belongs_to_the_phone_that_asks(): void
    {
        $first = $this->phone();
        $second = $this->phone(token: 'ExpoPushToken[telefon-iki]');

        $this->as($first)->deleteJson('/api/v1/profile/push-device')->assertOk()->assertJsonPath('data.enabled', false);
        $this->as($first)->getJson('/api/v1/profile/push-device')->assertJsonPath('data', ['available' => true, 'enabled' => false]);
        $this->as($second)->getJson('/api/v1/profile/push-device')->assertJsonPath('data', ['available' => true, 'enabled' => true]);
    }

    public function test_a_phone_belongs_to_its_last_session_only(): void
    {
        $this->phone();
        $other = User::factory()->create();
        $session = $this->phone($other);
        // Expo adresi yenilerse aynı oturumun eski adresi kalmaz.
        $this->as($session)->putJson('/api/v1/profile/push-device', ['token' => 'ExponentPushToken[yeni]', 'platform' => 'android'])->assertOk();

        $this->assertSame([[$other->id, 'ExponentPushToken[yeni]']], PushDevice::get()->map(fn (PushDevice $d) => [$d->user_id, $d->token])->all());
    }

    public function test_only_a_real_phone_session_with_a_real_address_can_register(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile/push-device', ['token' => self::PHONE, 'platform' => 'ios'])
            ->assertForbidden()->assertJsonPath('message', 'Anlık bildirim yalnızca mobil uygulamada açılır.');

        $session = $this->user->createToken('iPhone')->plainTextToken;
        foreach (['ExponentPushToken[]', 'https://example.test', "ExponentPushToken[a]\nb", 'ExponentPushToken[a b]', ['x']] as $bad) {
            $this->as($session)->putJson('/api/v1/profile/push-device', ['token' => $bad, 'platform' => 'ios'])->assertUnprocessable()->assertJsonValidationErrors('token');
        }
        $this->as($session)->putJson('/api/v1/profile/push-device', ['token' => self::PHONE, 'platform' => 'web'])->assertJsonValidationErrors('platform');

        $demo = User::factory()->create(['is_demo' => true])->createToken('demo')->plainTextToken;
        $this->as($demo)->putJson('/api/v1/profile/push-device', ['token' => self::PHONE, 'platform' => 'ios'])->assertForbidden()->assertJsonPath('code', 'demo_restricted');
        $this->as($demo)->getJson('/api/v1/profile/push-device')->assertJsonPath('data.available', false);
        $this->assertDatabaseCount('push_devices', 0);
    }

    public function test_a_signed_out_phone_is_forgotten(): void
    {
        $session = $this->phone();
        $this->as($session)->postJson('/api/v1/logout')->assertOk();
        $this->assertDatabaseCount('push_devices', 0);

        // Süresi dolan oturumun satırı silinene kadar da bildirim gitmez.
        $this->phone();
        Http::fake();
        $this->travel((int) config('sanctum.expiration') + 1)->minutes();
        $this->spend();
        $this->assertDatabaseCount('push_devices', 1);
        Http::assertNothingSent();
    }

    public function test_a_notification_already_read_is_not_pushed(): void
    {
        Http::fake();
        $this->phone();
        config(['push.enabled' => false]);
        $this->spend();
        $notification = $this->user->notifications()->sole();
        $notification->markAsRead();

        (new SendPushNotification($notification->id))->handle(app(ExpoPush::class));
        (new SendPushNotification('silinmis-bildirim'))->handle(app(ExpoPush::class));

        Http::assertNothingSent();
    }

    public function test_a_phone_that_removed_the_app_is_dropped(): void
    {
        $this->phone();
        Http::fake(['*/push/send' => Http::response(['data' => [['status' => 'error', 'message' => 'x', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $this->spend();
        $this->assertDatabaseCount('push_devices', 0);
    }

    public function test_receipts_drop_removed_phones_and_leave_the_others(): void
    {
        $this->phone();
        $this->phone(token: 'ExpoPushToken[telefon-iki]');
        [$gone, $kept] = PushDevice::orderBy('id')->pluck('id')->all();
        Http::fake(['*/push/getReceipts' => Http::response(['data' => [
            'a' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
            'b' => ['status' => 'ok'],
            'yabanci' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
        ]])]);

        (new CheckPushReceipts(['a' => $gone, 'b' => $kept, 'c' => $kept]))->handle(app(ExpoPush::class));

        Http::assertSent(fn (Request $r) => $r->data() === ['ids' => ['a', 'b', 'c']]);
        $this->assertSame([$kept], PushDevice::pluck('id')->all());
    }

    public function test_failures_are_retried_and_never_name_the_phone(): void
    {
        config(['push.access_token' => 'gizli-anahtar']);
        $message = [['to' => self::PHONE]];
        $answers = [
            [fn () => throw new ConnectionException('exp.host '.self::PHONE), 'yanıt vermedi'],
            [Http::response(['errors' => [['code' => 'TOO_MANY_REQUESTS', 'message' => self::PHONE]]], 429), 'HTTP 429 (TOO_MANY_REQUESTS)'],
            [Http::response('<html>', 502), 'HTTP 502'],
            [Http::response(['data' => []]), 'eksik'],
        ];
        $sequence = $answers;
        Http::fake(function (Request $r) use (&$sequence) {
            $this->assertSame(['Bearer gizli-anahtar'], $r->header('Authorization'));
            $answer = array_shift($sequence)[0];

            return $answer instanceof \Closure ? $answer() : $answer;
        });

        foreach ($answers as [, $expected]) {
            try {
                app(ExpoPush::class)->send($message);
                $this->fail('Hata bekleniyordu.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
                $this->assertStringNotContainsString('telefon-Bir', $e->getMessage());
                $this->assertNull($e->getPrevious());
            }
        }
    }

    public function test_the_phone_stays_silent_at_night(): void
    {
        $at = fn (string $local) => SendPushNotification::morning(CarbonImmutable::parse($local, 'Europe/Istanbul')->utc())?->setTimezone('Europe/Istanbul')->format('d H:i');

        $this->assertNull($at('2026-12-27 08:00'));
        $this->assertNull($at('2026-12-27 21:59'));
        $this->assertSame('28 08:00', $at('2026-12-27 22:00'));
        $this->assertSame('27 08:00', $at('2026-12-27 00:15'));
        $this->assertSame('27 08:00', $at('2026-12-27 07:59'));

        Queue::fake();
        $this->phone();
        $this->travelTo(CarbonImmutable::parse('2026-12-28 00:15', 'Europe/Istanbul'));
        $this->spend();
        Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job) => $job->delay?->equalTo(CarbonImmutable::parse('2026-12-28 08:00', 'Europe/Istanbul')) === true);
    }
}
