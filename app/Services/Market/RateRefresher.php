<?php

namespace App\Services\Market;

use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Kaynaktan alıp yazar. Zamanlanmış görev ve geciken görevi telafi eden sayfa ortak kullanır (ADR 0034). */
final class RateRefresher
{
    public function __construct(private TruncgilClient $truncgil, private TcmbClient $tcmb, private MarketRates $rates) {}

    /** @return array{ok: bool, message: string} */
    public function main(): array
    {
        return $this->refresh('Trunçgil', $this->truncgil->fetch(...));
    }

    /** @return array{ok: bool, message: string} */
    public function fallback(): array
    {
        return $this->refresh('TCMB', $this->tcmb->fetch(...));
    }

    /**
     * Zamanlayıcı durmuş ya da seyrek çalışıyorsa fiyatı o an alır. Kaç kişi
     * bakarsa baksın kilit yüzünden dakikada en çok bir istek gider; beklenmez,
     * kilidi alamayan eldeki fiyatı görür. Zamanlayıcı çalışırken hiç devreye girmez.
     */
    public function whenOverdue(): void
    {
        if (config('market.enabled')
            && $this->rates->olderThan((int) config('market.on_demand_seconds'), MarketSymbol::HEADLINE)
            && Cache::add('market:on-demand', true, 55)) {
            $this->main();
        }
    }

    /**
     * @param  callable(): list<Quote>  $fetch
     * @return array{ok: bool, message: string}
     */
    private function refresh(string $name, callable $fetch): array
    {
        try {
            $quotes = $fetch();
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $result = $this->rates->store($quotes);
        if ($result['rejected'] !== []) {
            Log::warning('MARKET_RATE_REJECTED', ['source' => $name, 'symbols' => $result['rejected']]);
        }

        return ['ok' => true, 'message' => "{$name}: {$result['stored']} fiyat alındı"
            .($result['rejected'] !== [] ? ', reddedilen: '.implode(', ', $result['rejected']) : '').'.'];
    }
}
