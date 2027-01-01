<?php

namespace App\Services\Portfolio;

use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Domain\Portfolio\Ledger;
use App\Domain\Portfolio\Oversold;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Models\SavingsCircleRound;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use App\Services\Market\MarketRates;
use App\Services\Market\RateHistory;
use App\Support\BusinessDate;
use App\View\AssetText;
use App\View\Privacy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alış ve satış kayıtları (ADR 0040). Hesap seçildiyse tutar, karşı ucu boş
 * bir transferle hesaptan düşer ya da hesaba girer: gelir ve gider sayılmaz.
 * Kayıt ile transferi hep birlikte değişir.
 *
 * Her yazma önce hesabı, sonra kullanıcıyı kilitler; eldekinden fazla satış bu
 * kilit altında, varlığın bütün defteri yeniden yürütülerek reddedilir.
 */
final class PortfolioTrades
{
    /** Kilitlenmede (deadlock) yeniden deneme. */
    private const ATTEMPTS = 3;

    public function __construct(
        private Portfolio $portfolio,
        private MarketRates $rates,
        private RateHistory $history,
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    /**
     * Fiyat yazılmadıysa: bugün için ekrandaki güncel fiyat, geçmiş gün için o
     * günün kayıtlı alış fiyatı. Hafta sonu ve tatilde önceki iş gününün fiyatı
     * geçerlidir; kaynağa ulaşılamadığı için boş kalan güne eski fiyat yazılmaz.
     *
     * @return array{day: string, price: int}|null day: fiyatın ait olduğu gün.
     */
    public function suggestedPrice(MarketSymbol $symbol, bool $sell, string $day): ?array
    {
        if ($day === BusinessDate::todayString()) {
            $rate = $this->rates->current()[$symbol->value] ?? null;

            return $rate === null ? null : ['day' => BusinessDate::dateOf($rate->quotedAt)->toDateString(), 'price' => $sell ? $rate->buy : $rate->sell];
        }

        $known = $this->history->on($symbol->value, $day);

        return $known !== null && ($known['day'] === $day || $this->rates->reachedOn($symbol->value, $day)) ? $known : null;
    }

    /** @param  array{symbol: MarketSymbol, side: string, traded_on: string, quantity: int, price: int, fee_minor: int, note: string|null}  $data */
    public function create(int $userId, array $data, ?int $accountId): PortfolioTrade
    {
        return DB::transaction(function () use ($userId, $data, $accountId) {
            $accounts = $this->lock($userId, [$accountId]);
            if (PortfolioTrade::where('user_id', $userId)->count() >= PortfolioTrade::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('portfolio.error.limit', ['max' => PortfolioTrade::MAX_PER_USER])]);
            }

            $trade = new PortfolioTrade([...$data, 'user_id' => $userId]);
            $trade->transfer_id = $this->openTransfer($trade, $accountId, $accounts);
            $trade->save();
            $this->ensureHeld($userId, $trade->symbol, 'quantity');
            $this->audit->created('portfolio_trade', $trade);

            return $trade;
        }, self::ATTEMPTS);
    }

    /** @param  array{symbol: MarketSymbol, side: string, traded_on: string, quantity: int, price: int, fee_minor: int, note: string|null}  $data */
    public function update(PortfolioTrade $trade, array $data, ?int $accountId): void
    {
        DB::transaction(function () use ($trade, $data, $accountId) {
            [$locked, $accounts] = $this->lockTrade($trade, $accountId);
            $before = $this->audit->snapshot($locked);
            $symbols = [$locked->symbol];
            $cash = fn (?int $account) => [$account, $locked->toTrade()->cash(), $locked->traded_on->toDateString(), $locked->symbol];
            $old = $cash($locked->accountId());
            $locked->fill($data);

            // Parası değişmeyen kaydın (not düzeltme gibi) transferine dokunulmaz.
            if ($old !== $cash($accountId)) {
                $transfer = $locked->transfer;
                $locked->transfer_id = $this->openTransfer($locked, $accountId, $accounts);
                $locked->save();
                $this->closeTransfer($transfer, $accounts);
            }
            $locked->save();
            if ($locked->symbol !== $symbols[0]) {
                $symbols[] = $locked->symbol;
            }
            foreach ($symbols as $symbol) {
                $this->ensureHeld((int) $locked->user_id, $symbol, 'quantity');
            }
            $this->audit->updated('portfolio_trade', $locked, $before);
        }, self::ATTEMPTS);
    }

    /** @param  bool  $unlinked  Gün takibi kendi kaydını sildiriyor; bağını önceden çözmüştür (ADR 0094). */
    public function delete(PortfolioTrade $trade, bool $unlinked = false): void
    {
        DB::transaction(function () use ($trade, $unlinked) {
            [$locked, $accounts] = $this->lockTrade($trade, null, $unlinked);
            $before = $this->audit->snapshot($locked);
            $transfer = $locked->transfer;
            $locked->delete();
            $this->closeTransfer($transfer, $accounts);
            $this->ensureHeld((int) $locked->user_id, $locked->symbol, 'form');
            $this->audit->deleted('portfolio_trade', $locked, $before);
        }, self::ATTEMPTS);
    }

    /** Altın ve döviz TL ile alınır; karta yazılan alış ekstre hesabını bozardı. */
    public static function accepts(Account $account): bool
    {
        return $account->currency === Currency::TRY->value && $account->type !== Account::CREDIT_CARD;
    }

    /**
     * Hesaplar kimlik sırasıyla (CreateTransfer ile aynı sıra), sonra kullanıcı.
     *
     * @param  list<int|null>  $accountIds
     * @return array<int, Account>
     */
    private function lock(int $userId, array $accountIds): array
    {
        $ids = array_values(array_unique(array_filter($accountIds)));
        $accounts = [];
        if ($ids !== []) {
            foreach (Account::where('user_id', $userId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $account) {
                $accounts[$account->id] = $account;
            }
        }
        User::whereKey($userId)->lockForUpdate()->firstOrFail();

        return $accounts;
    }

    /** @return array{0: PortfolioTrade, 1: array<int, Account>} */
    private function lockTrade(PortfolioTrade $trade, ?int $accountId, bool $unlinked = false): array
    {
        // Hesaplar kayıttan önce kilitlendiği için bağ kilitsiz okunur, kilit altında doğrulanır.
        $linked = PortfolioTrade::with('transfer')->whereKey($trade->id)->firstOrFail();
        $accounts = $this->lock((int) $linked->user_id, [$linked->accountId(), $accountId]);
        $locked = PortfolioTrade::whereKey($trade->id)->lockForUpdate()->firstOrFail();
        if ($locked->transfer_id !== $linked->transfer_id) {
            throw ValidationException::withMessages(['form' => __('portfolio.error.changed')]);
        }

        // Günden gelen kayıt gündeki işaretle birlikte değişir; tek başına değişse iki taraf ayrışır.
        if (! $unlinked && SavingsCircleRound::where('portfolio_trade_id', $locked->id)->exists()) {
            throw ValidationException::withMessages(['form' => __('portfolio.error.circle')]);
        }

        return [$locked, $accounts];
    }

    /** @param  array<int, Account>  $accounts  Kilitli hesaplar. */
    private function openTransfer(PortfolioTrade $trade, ?int $accountId, array $accounts): ?int
    {
        if ($accountId === null) {
            return null;
        }
        $account = $accounts[$accountId] ?? null;
        if ($account === null || ! self::accepts($account) || $account->isArchived()) {
            throw ValidationException::withMessages(['account_id' => __('portfolio.error.account')]);
        }

        $cash = $trade->toTrade()->cash();
        $transfer = Transfer::create([
            'user_id' => $trade->user_id,
            'from_account_id' => $cash < 0 ? $account->id : null,
            'to_account_id' => $cash < 0 ? null : $account->id,
            'amount' => Money::ofMinor(abs($cash), Currency::TRY),
            'date' => $trade->traded_on->toDateString(),
            'description' => __('portfolio.transfer.'.$trade->side, ['asset' => __('rates.symbols.'.$trade->symbol->value)]),
        ]);
        $this->audit->created('transfer', $transfer);
        DB::afterCommit(fn () => $this->log->transferCreated(
            (int) $transfer->user_id, $transfer->id, $transfer->from_account_id, $transfer->to_account_id, Currency::TRY->value,
        ));

        return $transfer->id;
    }

    /**
     * Arşivdeki hesabın bakiyesi sessizce değişmesin: önce arşivden çıkarılır.
     *
     * @param  array<int, Account>  $accounts
     */
    private function closeTransfer(?Transfer $transfer, array $accounts): void
    {
        if ($transfer === null) {
            return;
        }
        $account = $accounts[$transfer->from_account_id ?? $transfer->to_account_id] ?? null;
        if ($account === null || $account->isArchived()) {
            throw ValidationException::withMessages(['form' => __('portfolio.error.archived')]);
        }
        $before = $this->audit->snapshot($transfer);
        $transfer->delete();
        $this->audit->deleted('transfer', $transfer, $before);
        DB::afterCommit(fn () => $this->log->transferDeleted((int) $transfer->user_id, $transfer->id));
    }

    /** Hiçbir gün eldekinden fazla satılmamış olmalı. */
    private function ensureHeld(int $userId, MarketSymbol $symbol, string $field): void
    {
        $ledger = new Ledger;
        try {
            foreach ($this->portfolio->trades($userId, symbol: $symbol->value)[$symbol->value] ?? [] as $trade) {
                $ledger->apply($trade);
            }
        } catch (Oversold $e) {
            $locale = app()->getLocale();
            throw ValidationException::withMessages([$field => __('portfolio.error.oversold', [
                'date' => CarbonImmutable::parse($e->trade->day)->locale($locale)->translatedFormat('j F Y'),
                'held' => AssetText::quantity($e->held, $symbol, $locale, Privacy::enabled()),
                'sold' => AssetText::quantity($e->trade->quantity, $symbol, $locale, Privacy::enabled()),
            ])]);
        }
    }
}
