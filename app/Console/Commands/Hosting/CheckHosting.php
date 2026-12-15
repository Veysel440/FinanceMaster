<?php

namespace App\Console\Commands\Hosting;

use App\Services\Hosting\HostingCheck;
use Illuminate\Console\Command;

/** Paylaşımlı sunucu kurulum denetimi. Hata varsa çıkış kodu 1'dir. */
class CheckHosting extends Command
{
    protected $signature = 'finance:hosting:check';

    protected $description = 'Paylaşımlı sunucuda kurulumu denetler (değerleri göstermez)';

    public function handle(HostingCheck $check): int
    {
        $count = [HostingCheck::OK => 0, HostingCheck::WARN => 0, HostingCheck::FAIL => 0];
        foreach ($check->run() as ['status' => $status, 'name' => $name, 'message' => $message]) {
            $count[$status]++;
            $this->line('['.mb_strtoupper($status)."] {$name}: {$message}");
        }
        $this->newLine();
        $this->line("{$count[HostingCheck::OK]} tamam, {$count[HostingCheck::WARN]} uyarı, {$count[HostingCheck::FAIL]} hata");

        return $count[HostingCheck::FAIL] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
