<?php

namespace App\Http\Resources\Reconciliation;

use App\Http\Resources\Planning\Money;
use App\Models\Account;
use App\Services\Reconciliation\Movement;
use App\Services\Reconciliation\Suggestion;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hesabın mutabakat durumu (ADR 0037). Bütün tutarlar hesabın birimindedir.
 *
 * @property array<string, mixed> $resource
 */
class ReconciliationStateResource extends JsonResource
{
    /** @param  array<string, mixed>  $resource  Reconciliations::state() sonucu. */
    public function __construct(array $resource, private Account $account)
    {
        parent::__construct($resource);
    }

    public function toArray($request)
    {
        $r = $this->resource;
        $c = $this->account->currency;
        $open = $r['open']?->setRelation('account', $this->account);
        $last = $r['last']?->setRelation('account', $this->account);
        $movements = fn (array $rows) => MovementResource::collection(array_map(fn (Movement $m) => ['movement' => $m, 'currency' => $c], $rows));

        return [
            'account_id' => (int) $this->account->id,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Süren mutabakat; yoksa null. Bakiyeler tutunca kendiliğinden tamamlanır. */
            'open' => $open === null ? null : [
                'reconciliation' => new ReconciliationResource($open),
                /** Kayıtlara göre o günün sonundaki bakiye. */
                'book_balance' => Money::decimal($r['book'], $c),
                /** Kayıtlardaki − bankadaki bakiye. Düzeltmeyle tamamlarken aynen geri gönderilir. */
                'difference' => Money::decimal($r['book'] - $open->bank_balance_minor, $c),
                /** Henüz onaylanmamış hareketler, yeniden eskiye (en çok 300 ve önceden bekleyenler). */
                'movements' => $movements($r['movements']),
                /** Farkın olası nedenleri, en olasısı önce; fark yoksa ya da bulunamadıysa boş. */
                'suggestions' => SuggestionResource::collection(array_map(fn (Suggestion $s) => ['suggestion' => $s, 'currency' => $c], $r['suggestions'])),
                /** `opening` düzeltmesi yapılabilir mi (yalnızca hesabın ilk mutabakatında)? */
                'can_fix_opening' => $last === null,
            ],
            /** Tamamlanmış son mutabakat; hiç yapılmadıysa null. */
            'last' => $last === null ? null : new ReconciliationResource($last),
            /** Son mutabakatta onaylanan kayıtlar sonradan ne kadar değişti; "0.00" ise her şey yerinde. */
            'drift' => Money::decimal($r['drift'], $c),
            /**
             * Sapmaya yol açmış olabilecek değişiklikler, en yenisi önce (en çok 5).
             *
             * @var list<array{action: 'transaction_updated'|'transaction_deleted'|'transfer_deleted'|'account_updated', type: string, id: int, name: string|null, at: string}>
             */
            'changed' => $r['changed'],
            /** Son mutabakatta "bankada yok" diye bekletilen hareketler. */
            'waiting' => $movements($r['waiting']),
        ];
    }
}
