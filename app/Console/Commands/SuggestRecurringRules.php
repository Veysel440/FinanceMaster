<?php

namespace App\Console\Commands;

use App\Services\Planning\RecurringSuggestionScanner;
use Illuminate\Console\Command;

/** Yeni kayıtlarla düzenli hâle gelen serileri bulur, kural önerir (ADR 0027). */
class SuggestRecurringRules extends Command
{
    protected $signature = 'finance:suggest-recurring';

    protected $description = 'Düzenli ödeme ve gelirleri bulur, tekrarlayan işlem olarak eklemeyi önerir.';

    public function handle(RecurringSuggestionScanner $scanner): int
    {
        $count = $scanner->scan();
        $this->info("{$count} düzenli işlem önerisi bildirildi.");

        return self::SUCCESS;
    }
}
