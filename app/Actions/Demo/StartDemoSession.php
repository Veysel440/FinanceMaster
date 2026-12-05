<?php

namespace App\Actions\Demo;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Demo\DemoData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Demo modunda ziyaretçiye örnek verili, geçici ve yalıtılmış bir hesap açar.
 *
 * - Her ziyaretçi kendi hesabını alır: ziyaretçiler birbirinin verisini
 *   göremez ve bozamaz (paylaşılan tek demo hesabı yoktur).
 * - Adres .invalid alan adındadır ve parola rastgeledir; hesaba yalnızca bu
 *   oturumla girilir, e-posta gönderilmez.
 * - Aynı anda en fazla demo.max_active hesap olabilir; istek ayrıca IP başına
 *   hız sınırlıdır. Süresi dolan hesaplar finance:prune-demo-users ile silinir.
 */
class StartDemoSession
{
    public const EMAIL_DOMAIN = 'demo.financemaster.invalid';

    public function __construct(private DemoData $data) {}

    public function handle(?string $ip, string $locale = 'tr'): User
    {
        if (! config('demo.enabled')) {
            throw new NotFoundHttpException;
        }

        $active = User::where('is_demo', true)
            ->where('created_at', '>=', now()->subHours((int) config('demo.ttl_hours')))
            ->count();
        if ($active >= (int) config('demo.max_active')) {
            throw new HttpException(503, 'Demo şu anda dolu. Lütfen biraz sonra yeniden deneyin.');
        }

        return DB::transaction(function () use ($ip, $locale) {
            $user = new User([
                'name' => $locale === 'en' ? 'Demo User' : 'Demo Kullanıcı',
                'email' => 'demo-'.Str::lower((string) Str::ulid()).'@'.self::EMAIL_DOMAIN,
                'password' => Str::random(64),
                'currency' => 'TRY',
                'locale' => $locale,
            ]);
            // Toplu atamaya kapalı alanlar açıkça yazılır.
            $user->forceFill(['is_demo' => true, 'email_verified_at' => now()])->save();

            $this->data->populate($user, random_int(1, PHP_INT_MAX));

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'user.demo_started',
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'before' => null,
                'after' => ['expires_in_hours' => (int) config('demo.ttl_hours')],
                'request_id' => app()->bound('request_id') ? app('request_id') : null,
                'ip' => $ip,
            ]);

            return $user;
        });
    }
}
