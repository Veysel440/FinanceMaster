<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Demo\DemoData;
use Illuminate\Database\Seeder;

/**
 * Arayüzü denemek için demo hesap ve 6 aylık örnek veri.
 * Yalnızca yerel/demo ortam içindir; tekrar çalıştırılınca demo verisini sıfırlar.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Giriş: demo@financemaster.test / demo-hesap-2026
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@financemaster.test';

    public const PASSWORD = 'demo-hesap-2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->warn('DemoSeeder canlı ortamda çalıştırılmaz.');

            return;
        }

        $user = User::updateOrCreate(
            ['email' => self::EMAIL],
            ['name' => 'Deniz Yılmaz', 'password' => self::PASSWORD, 'currency' => 'TRY', 'locale' => 'tr'],
        );

        // Her çalıştırmada demo verisi sıfırlanır ve aynı veri yeniden yazılır.
        $data = app(DemoData::class);
        $data->purge($user);
        $data->populate($user);

        $this->command->info('Demo hesabı hazır: '.self::EMAIL);
    }
}
