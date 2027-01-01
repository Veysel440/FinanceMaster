<?php

namespace App\Services\Circles;

use App\Models\SavingsCircle;
use App\Models\SavingsCircleRound;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gün kaydı ve dönemleri (ADR 0093). Hesap bakiyesine dokunmaz. */
final class SavingsCircles
{
    /**
     * Ekler ya da düzeltir. İşaretlenmiş dönemler olduğu gibi kalır; değişiklik yalnızca kalanlara uygulanır.
     *
     * @param  array{name: string, asset: string, quantity: int, shares: int, frequency: string, starts_on: string}  $data
     * @param  list<int>  $turns  Kullanıcının sırası olan dönemler; kura çekilmediyse eksik ya da boş.
     */
    public function save(int $userId, array $data, int $rounds, array $turns, ?SavingsCircle $circle = null): SavingsCircle
    {
        return DB::transaction(function () use ($userId, $data, $rounds, $turns, $circle) {
            $circle = $circle === null ? new SavingsCircle(['user_id' => $userId]) : $this->lock($circle);
            $done = $circle->exists ? $circle->rounds->whereNotNull('done_on') : collect();
            if ($rounds < (int) $done->max('number')) {
                throw ValidationException::withMessages(['rounds' => __('circle.error.rounds', ['number' => $done->max('number')])]);
            }
            if ($done->isNotEmpty() && $data['asset'] !== $circle->asset) {
                throw ValidationException::withMessages(['asset' => __('circle.error.asset')]);
            }
            $moved = $done->first(fn (SavingsCircleRound $r) => $r->mine !== in_array($r->number, $turns, true));
            if ($moved !== null) {
                throw ValidationException::withMessages(['turns' => __('circle.error.turnDone', ['number' => $moved->number])]);
            }

            $circle->fill($data);
            $redate = $circle->isDirty(['frequency', 'starts_on']);
            $circle->save();
            $circle->rounds()->where('number', '>', $rounds)->delete();
            $known = $circle->rounds()->get()->keyBy('number');
            for ($number = 1; $number <= $rounds; $number++) {
                $round = $known[$number] ?? new SavingsCircleRound(['savings_circle_id' => $circle->id, 'number' => $number]);
                if ($round->done_on !== null) {
                    continue;
                }
                $round->mine = in_array($number, $turns, true);
                // Elle değiştirilen gün, düzen değişmedikçe korunur.
                if ($redate || ! $round->exists) {
                    $round->due_on = $circle->dueOn($number);
                }
                $round->save();
            }

            return $circle;
        });
    }

    /** Dönemi verildi/alındı işaretler ya da işareti kaldırır. */
    public function mark(SavingsCircle $circle, int $number, bool $done, CarbonImmutable $today): void
    {
        DB::transaction(function () use ($circle, $number, $done, $today) {
            $circle = $this->lock($circle);
            $round = $circle->rounds->firstWhere('number', $number) ?? abort(404);
            if ($done !== ($round->done_on !== null)) {
                $done ? $this->complete($circle, $round, $today) : $round->update(['done_on' => null, 'quantity' => null]);
            }
        });
    }

    /** Günü geçmiş bütün dönemleri işaretler: gün sürerken kaydedildiyse tek tek uğraşılmaz. */
    public function markMissed(SavingsCircle $circle, CarbonImmutable $today): void
    {
        DB::transaction(function () use ($circle, $today) {
            $circle = $this->lock($circle);
            foreach ($circle->missed($today) as $round) {
                $this->complete($circle, $round, $today);
            }
        });
    }

    /** shortcut: gününden geç verilenin gerçek günü sorulmaz, toplanma günü yazılır; gerekirse işaretlerken tarih istenir. */
    private function complete(SavingsCircle $circle, SavingsCircleRound $round, CarbonImmutable $today): void
    {
        $round->update(['quantity' => $circle->amountOf($round), 'done_on' => $round->due_on->min($today)]);
    }

    /** Düzeltme ile işaretleme aynı anda gelirse birbirini beklesin. */
    private function lock(SavingsCircle $circle): SavingsCircle
    {
        $locked = SavingsCircle::whereKey($circle->id)->lockForUpdate()->first() ?? abort(404);

        return $locked->load('rounds');
    }
}
