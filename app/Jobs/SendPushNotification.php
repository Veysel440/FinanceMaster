<?php

namespace App\Jobs;

use App\Http\Resources\Notification\NotificationResource;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\Ops\OpsAlerter;
use App\Services\Push\ExpoPush;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Uygulama içi bir bildirimi kullanıcının telefonlarına haber verir (ADR 0083).
 * Kilit ekranında ve aracı hizmetlerde görüneceği için yalnızca başlık gider;
 * tutar, ad ve ayrıntı uygulamada kalır.
 */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const MAX_DEVICES = 20;

    /** Bu kadar saniye ulaşılamayan telefona artık gönderilmez: "yarın ödemen var" eskir. */
    private const TTL_SECONDS = 86_400;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly string $notificationId) {}

    /** Bildirim yazılınca çağrılır; gece yazılan sabahı bekler. */
    public static function announce(User $user, DatabaseNotification $notification): void
    {
        if (config('push.enabled') && PushDevice::where('user_id', $user->id)->exists()) {
            self::dispatch((string) $notification->id)->delay(self::morning(CarbonImmutable::now()))->afterCommit();
        }
    }

    /** Sessiz saatlerdeyse biteceği an, değilse null. */
    public static function morning(CarbonImmutable $now): ?CarbonImmutable
    {
        $local = $now->setTimezone(BusinessDate::timezone());
        $until = (int) config('push.quiet_until');

        return match (true) {
            $local->hour < $until => $local->setTime($until, 0),
            $local->hour >= (int) config('push.quiet_from') => $local->addDay()->setTime($until, 0),
            default => null,
        };
    }

    public function handle(ExpoPush $expo): void
    {
        $notification = DatabaseNotification::find($this->notificationId);
        $user = $notification?->notifiable;
        // Beklerken uygulamada ya da web'de okunmuş olabilir.
        if (! $user instanceof User || $notification->read_at !== null) {
            return;
        }

        $devices = PushDevice::where('user_id', $user->id)->signedIn()->latest('id')->limit(self::MAX_DEVICES)->get();
        if ($devices->isEmpty()) {
            return;
        }

        $message = [
            'title' => __((string) ($notification->data['title'] ?? ''), [], $user->locale),
            'body' => __('Ayrıntıyı uygulamada gör.', [], $user->locale),
            'data' => ['id' => $notification->id, 'url' => NotificationResource::internalPath($notification->data['url'] ?? null)],
            'sound' => 'default',
            'channelId' => 'default',
            'ttl' => self::TTL_SECONDS,
            // Yanıtı kaybolan gönderim yinelenirse telefonda ikinci bildirim görünmez.
            'collapseId' => $notification->id,
            'tag' => $notification->id,
        ];
        $tickets = $expo->send($devices->map(fn (PushDevice $d) => ['to' => $d->token, ...$message])->all());

        $sent = [];
        foreach ($devices->values() as $i => $device) {
            isset($tickets[$i]['id']) ? $sent[$tickets[$i]['id']] = $device->id : self::settle($device->id, $tickets[$i]);
        }
        if ($sent !== []) {
            CheckPushReceipts::dispatch($sent)->delay(now()->addMinutes(20));
        }
    }

    /**
     * Expo'nun yanıtını işler: uygulaması silinmiş telefonun kaydı kalkar, başka hata yöneticiye bildirilir.
     *
     * @param  array{status?: string, details?: array{error?: string}}  $answer
     */
    public static function settle(int $deviceId, array $answer): void
    {
        if (($answer['status'] ?? null) === 'ok') {
            return;
        }
        $error = $answer['details']['error'] ?? 'bilinmeyen';
        if ($error === 'DeviceNotRegistered') {
            PushDevice::whereKey($deviceId)->delete();
        } else {
            app(OpsAlerter::class)->alert('PUSH_REJECTED', 'push:'.$error, 'Anlık bildirim gönderilemedi', ["Expo'nun hatası: {$error}"], ['error' => $error]);
        }
    }
}
