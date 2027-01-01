<?php

namespace App\Services\Circles;

use App\Models\PortfolioTrade;
use App\Models\SavingsCircle;
use App\Models\SavingsCircleRound;
use App\Models\User;
use App\Services\Debts\DebtCash;
use App\Services\Portfolio\PortfolioTrades;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gün kaydı ve dönemleri (ADR 0093), istenirse hesaptaki ya da portföydeki karşılıklarıyla (ADR 0094).
 * Kilit sırası: hesaplar, kullanıcı, gün.
 */
final class SavingsCircles
{
    private const ATTEMPTS = 3;

    public function __construct(private DebtCash $cash, private PortfolioTrades $trades) {}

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

    /**
     * Dönemi verildi/alındı işaretler. İstenirse parayı hesaba, altını portföye aynı anda yazar (ADR 0094):
     * gelir ve gider sayılmaz, işaret kalkınca o kayıt da silinir. Zaten işaretliyse hiçbir şey yazmaz.
     *
     * @param  string|null  $day  Gerçek gün; verilmezse toplanma günü, henüz gelmediyse bugün.
     * @param  int|null  $paidMinor  Altın gününde kuyumcuya ödenen TL; yalnızca hesap seçildiyse.
     */
    public function mark(SavingsCircle $circle, int $number, CarbonImmutable $today, ?string $day = null, ?int $accountId = null, ?int $paidMinor = null, bool $portfolio = false): void
    {
        DB::transaction(function () use ($circle, $number, $today, $day, $accountId, $paidMinor, $portfolio) {
            $accounts = $this->cash->lock($circle->user_id, [$accountId]);
            User::whereKey($circle->user_id)->lockForUpdate()->firstOrFail();
            $circle = $this->lock($circle);
            $round = $circle->rounds->firstWhere('number', $number) ?? abort(404);
            if ($round->done_on !== null) {
                return;
            }
            $day ??= $round->due_on->min($today)->toDateString();
            $quantity = $circle->amountOf($round);
            $text = __('circle.entry', ['name' => $circle->name, 'number' => $number]);
            $currency = $circle->currency();
            if ($portfolio) {
                $round->portfolio_trade_id = $this->trade($circle, $round, $quantity, $day, $text)->id;
            } elseif ($accountId !== null) {
                if ($currency === null && ($round->mine || $paidMinor === null)) {
                    throw ValidationException::withMessages($round->mine ? ['target' => __('circle.error.target')] : ['paid' => __('circle.error.paid')]);
                }
                $minor = $currency === null ? (int) $paidMinor : SavingsCircle::minor($quantity);
                $account = $this->cash->account($accounts, $accountId, $currency ?? 'TRY', 'target');
                $round->transfer_id = $this->cash->open($account, $round->mine ? $minor : -$minor, $day, $text);
            }
            $round->fill(['done_on' => $day, 'quantity' => $quantity])->save();
        }, self::ATTEMPTS);
    }

    /** İşareti ve onunla yazılan hesap ya da portföy kaydını geri alır. */
    public function unmark(SavingsCircle $circle, int $number): void
    {
        $this->unlink($circle, function (SavingsCircle $circle) use ($number) {
            $round = $circle->rounds->firstWhere('number', $number) ?? abort(404);

            return new Collection([$round]);
        });
    }

    /** Günü, bütün dönemlerini ve onlarla yazılan hesap ve portföy kayıtlarını siler. */
    public function delete(SavingsCircle $circle): void
    {
        $this->unlink($circle, fn (SavingsCircle $circle) => $circle->rounds, fn (SavingsCircle $circle) => $circle->delete());
    }

    /** Günü geçmiş bütün dönemleri işaretler: gün sürerken kaydedildiyse tek tek uğraşılmaz. */
    public function markMissed(SavingsCircle $circle, CarbonImmutable $today): void
    {
        DB::transaction(function () use ($circle, $today) {
            $circle = $this->lock($circle);
            foreach ($circle->missed($today) as $round) {
                $round->update(['quantity' => $circle->amountOf($round), 'done_on' => $round->due_on->min($today)]);
            }
        });
    }

    /** Altın ve döviz portföyden çıkar ya da portföye girer; iki yönde de o günün alış fiyatıyla, net varlık değişmesin. */
    private function trade(SavingsCircle $circle, SavingsCircleRound $round, int $quantity, string $day, string $note): PortfolioTrade
    {
        $symbol = $circle->symbol() ?? throw ValidationException::withMessages(['target' => __('circle.error.target')]);
        $price = $this->trades->suggestedPrice($symbol, true, $day) ?? throw ValidationException::withMessages(['target' => __('circle.error.noPrice')]);
        try {
            return $this->trades->create($circle->user_id, [
                'symbol' => $symbol, 'side' => $round->mine ? 'buy' : 'sell', 'traded_on' => $day,
                'quantity' => $quantity, 'price' => $price['price'], 'fee_minor' => 0, 'note' => $note,
            ], null);
        } catch (ValidationException $e) {
            // Portföy formunun alan adı burada yoktur: elindekinden fazlası seçeneğin yanında yazılır.
            throw ValidationException::withMessages(['target' => collect($e->errors())->flatten()->first()]);
        }
    }

    /**
     * @param  Closure(SavingsCircle): Collection<int, SavingsCircleRound>  $pick  Kilitli günün çözülecek dönemleri.
     * @param  (Closure(SavingsCircle): mixed)|null  $then  Bağlar çözülünce, kayıtlar silinmeden.
     */
    private function unlink(SavingsCircle $circle, Closure $pick, ?Closure $then = null): void
    {
        DB::transaction(function () use ($circle, $pick, $then) {
            // Hesaplar günden önce kilitlenir; araya giren işaretin hesabı kilitsiz kalırsa close() reddeder.
            $accounts = $this->cash->lock($circle->user_id, [], SavingsCircleRound::where('savings_circle_id', $circle->id)->pluck('transfer_id')->values()->all());
            User::whereKey($circle->user_id)->lockForUpdate()->firstOrFail();
            $circle = $this->lock($circle);
            $rounds = $pick($circle);
            $transfers = $rounds->pluck('transfer_id')->all();
            $trades = PortfolioTrade::whereIn('id', $rounds->pluck('portfolio_trade_id')->filter())->orderBy('id')->get();
            foreach ($rounds as $round) {
                $round->update(['done_on' => null, 'quantity' => null, 'transfer_id' => null, 'portfolio_trade_id' => null]);
            }
            if ($then !== null) {
                $then($circle);
            }
            $this->cash->close($transfers, $accounts);
            // Önce çıkışlar: girenler önce silinse, arada elde olmayan altın verilmiş görünürdü.
            foreach ($trades->sortByDesc('side') as $trade) {
                $this->trades->delete($trade, unlinked: true);
            }
        }, self::ATTEMPTS);
    }

    /** Düzeltme ile işaretleme aynı anda gelirse birbirini beklesin. */
    private function lock(SavingsCircle $circle): SavingsCircle
    {
        $locked = SavingsCircle::whereKey($circle->id)->lockForUpdate()->first() ?? abort(404);

        // Kilitli okuma: araya giren işaret, işlemin ilk okumasındaki görüntüde yoktur.
        return $locked->setRelation('rounds', $locked->rounds()->lockForUpdate()->get());
    }
}
