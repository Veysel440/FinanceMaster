<?php

namespace App\Services\Zakat;

use App\Domain\Zakat\ZakatRules;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Zekât yılı, kesinleşen yıllar ve verilenler (ADR 0102). */
final class ZakatBook
{
    public function __construct(private ZakatStatement $statement) {}

    /** Sıradaki zekât günü; başlangıç yazılmadıysa null. */
    public function dueOn(int $userId): ?CarbonImmutable
    {
        $started = ZakatSetting::find($userId)?->started_on;
        if ($started === null) {
            return null;
        }
        $last = ZakatYear::where('user_id', $userId)->max('due_on');

        return ZakatRules::next($started, $last === null ? null : CarbonImmutable::parse((string) $last));
    }

    /** Kesinleşen zekâttan kalan; eksi ise önceden verilen. */
    public function remaining(int $userId): int
    {
        return (int) ZakatYear::where('user_id', $userId)->sum('amount_minor')
            - (int) ZakatPayment::where('user_id', $userId)->where('kind', ZakatPayment::ZAKAT)->sum('amount_minor');
    }

    /** @param  list<string>  $counted  İşaretli kalemler. */
    public function save(int $userId, ?string $startedOn, array $counted, CarbonImmutable $today): void
    {
        $choices = [];
        foreach ($this->statement->for($userId, $today)['lines'] as $line) {
            $checked = in_array($line->key, $counted, true);
            if ($checked !== $line->default) {
                $choices[$line->key] = $checked;
            }
        }
        ZakatSetting::updateOrCreate(['user_id' => $userId], ['started_on' => $startedOn, 'choices' => $choices]);
    }

    /** Günü gelen yılı bugünkü hesapla kesinleştirir. Günü gelmediyse ya da nisaba ulaşılmadıysa false. */
    public function record(int $userId, CarbonImmutable $today): bool
    {
        return DB::transaction(function () use ($userId, $today) {
            ZakatSetting::whereKey($userId)->lockForUpdate()->first();
            $due = $this->dueOn($userId);
            $now = $this->statement->for($userId, $today);
            if ($due === null || $due->gt($today) || ! $now['due'] || $now['missing']) {
                return false;
            }
            ZakatYear::create(['user_id' => $userId, 'due_on' => $due->toDateString(), 'recorded_on' => $today->toDateString(), 'nisab_minor' => $now['nisab'], 'assets_minor' => $now['assets'], 'debts_minor' => $now['debts'], 'amount_minor' => $now['amount']]);

            return true;
        });
    }
}
