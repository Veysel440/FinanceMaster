<?php

namespace App\Services\Demo;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hazır demo havuzu. Örnek verili bir hesabı hazırlamak yüzlerce yazma
 * demektir; küçük bir sunucuda bu onlarca saniye sürer. Zamanlayıcı birkaç
 * hesabı önceden hazırlar (fill), ziyaretçi bastığında biri ona verilir
 * (claim) ve bekleme olmaz.
 *
 * - Havuzdaki hesap: is_demo = true, demo_claimed_at = null. Rastgele
 *   parolası ve .invalid adresi vardır; oturum açılamaz, kimseye görünmez.
 * - Örnek verinin tarihleri hazırlandığı güne göredir; bu yüzden yalnızca
 *   bugün hazırlananlar verilir, eskileri silinir (pruneStale).
 * - Aynı hesap iki ziyaretçiye verilemez: satır kilitlenir, kilitli satır
 *   atlanır (SKIP LOCKED) ve sahiplenme aynı işlemde yazılır.
 */
class DemoPool
{
    public const EMAIL_DOMAIN = 'demo.financemaster.invalid';

    public function __construct(private DemoData $data) {}

    /** Örnek verili yeni bir demo hesabı; $claimed false ise havuza girer. */
    public function create(string $locale, bool $claimed): User
    {
        return DB::transaction(function () use ($locale, $claimed) {
            $user = new User([
                'name' => self::displayName($locale),
                'email' => 'demo-'.Str::lower((string) Str::ulid()).'@'.self::EMAIL_DOMAIN,
                'password' => Str::random(64),
                'currency' => 'TRY',
                'locale' => $locale,
            ]);
            // Toplu atamaya kapalı alanlar açıkça yazılır.
            $user->forceFill([
                'is_demo' => true,
                'email_verified_at' => now(),
                'demo_claimed_at' => $claimed ? now() : null,
            ])->save();

            $this->data->populate($user, random_int(1, PHP_INT_MAX));

            return $user;
        });
    }

    /**
     * Havuzdan bugün hazırlanmış bir hesabı ziyaretçiye verir; yoksa null.
     * Çağıran açık bir DB işlemi içinde olmalıdır (kilit işlem sonuna kadar sürer).
     */
    public function claim(string $locale): ?User
    {
        $user = $this->available()
            ->orderBy('id')
            ->lock('for update skip locked')
            ->first();

        if ($user === null) {
            return null;
        }

        $user->forceFill([
            'name' => self::displayName($locale),
            'locale' => $locale,
            'demo_claimed_at' => now(),
        ])->save();

        return $user;
    }

    /** Havuzu demo.pool_size'a tamamlar; hazırlanan hesap sayısını döner. */
    public function fill(): int
    {
        if (! config('demo.enabled')) {
            return 0;
        }

        $missing = (int) config('demo.pool_size') - $this->available()->count();
        for ($i = 0; $i < $missing; $i++) {
            $this->create('tr', claimed: false);
        }

        return max(0, $missing);
    }

    /**
     * Verilmeyecek havuz hesaplarını siler: dünden kalanlar ve demo modu
     * kapalıysa hepsi. Silinen sayısını döner.
     */
    public function pruneStale(): int
    {
        $query = User::where('is_demo', true)->whereNull('demo_claimed_at');
        if (config('demo.enabled')) {
            $query->where('created_at', '<', today());
        }

        $count = 0;
        $query->chunkById(50, function ($users) use (&$count) {
            foreach ($users as $user) {
                $this->data->purge($user, deleteUser: true);
                $count++;
            }
        });

        return $count;
    }

    /** @return Builder<User> */
    private function available(): Builder
    {
        return User::where('is_demo', true)
            ->whereNull('demo_claimed_at')
            ->where('created_at', '>=', today());
    }

    private static function displayName(string $locale): string
    {
        return $locale === 'en' ? 'Demo User' : 'Demo Kullanıcı';
    }
}
