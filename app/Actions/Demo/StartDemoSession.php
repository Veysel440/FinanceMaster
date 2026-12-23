<?php

namespace App\Actions\Demo;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Demo\DemoPool;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Demo modunda ziyaretçiye örnek verili, geçici ve yalıtılmış bir hesap verir.
 *
 * - Her ziyaretçi kendi hesabını alır: ziyaretçiler birbirinin verisini
 *   göremez ve bozamaz (paylaşılan tek demo hesabı yoktur).
 * - Adres .invalid alan adındadır ve parola rastgeledir; hesaba yalnızca bu
 *   oturumla girilir, e-posta gönderilmez.
 * - Hesap önce hazır havuzdan alınır (DemoPool); havuz boşsa istek anında
 *   hazırlanır.
 * - Aynı anda en fazla demo.max_active hesap ziyaretçide olabilir; istek
 *   ayrıca IP başına hız sınırlıdır. Ömrü dolan hesaplar
 *   finance:prune-demo-users ile silinir.
 */
class StartDemoSession
{
    public const EMAIL_DOMAIN = DemoPool::EMAIL_DOMAIN;

    public function __construct(private DemoPool $pool) {}

    public function handle(?string $ip, string $locale = 'tr'): User
    {
        if (! config('demo.enabled')) {
            throw new NotFoundHttpException;
        }

        $active = User::where('is_demo', true)
            ->where('demo_claimed_at', '>=', now()->subHours((int) config('demo.ttl_hours')))
            ->count();
        if ($active >= (int) config('demo.max_active')) {
            throw new HttpException(503, __('Demo şu anda dolu. Lütfen biraz sonra yeniden deneyin.'));
        }

        return DB::transaction(function () use ($ip, $locale) {
            $user = $this->pool->claim($locale) ?? $this->pool->create($locale, claimed: true);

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
