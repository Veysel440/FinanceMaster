<?php

namespace App\Console\Commands;

use App\Services\Import\Isolation\ImportTempFiles;
use Illuminate\Console\Command;

/**
 * Ayrıştırmadan geride kalan ham ekstre kopyalarını siler (ADR 0031).
 * Normalde dosya ayrıştırma bitince, ölümcül hatada kapanış işleviyle
 * silinir; yalnızca SIGKILL ve bellek dolmasında kalabilir. Etkin bir
 * ayrıştırmanın dosyası kilitli olduğu için silinmez.
 */
class PruneImportTemp extends Command
{
    protected $signature = 'finance:import:prune-temp';

    protected $description = 'Ayrıştırmadan geride kalan eski geçici ekstre dosyalarını siler';

    public function handle(ImportTempFiles $files): int
    {
        $minutes = max(1, (int) config('imports.temp_max_age_minutes'));
        $removed = $files->prune($minutes * 60);
        $this->line("geçici ekstre dosyası: {$removed} silindi");

        return self::SUCCESS;
    }
}
