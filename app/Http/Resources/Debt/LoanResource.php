<?php

namespace App\Http\Resources\Debt;

use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use App\Models\Loan;
use App\Models\LoanPayment;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Banka kredisi (ADR 0043). Tutarlar kredinin para birimindedir. `payments`,
 * `upcoming` ve `can_undo` listede yoktur; tek kredi yanıtında gelir.
 *
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    public function toArray($request)
    {
        $c = (string) $this->currency;
        $schedule = $this->schedule();
        $open = $this->isOpen();

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** Taksitlerin çıktığı hesap. Arşivdeyse kredi bekler, taksit yazılmaz. */
            'account_id' => (int) $this->account_id,
            /** @var string|null */
            'account' => $this->account?->name,
            /** Faizin yazıldığı gider kategorisi. */
            'category_id' => (int) $this->category_id,
            /** @var string|null */
            'category' => $this->category?->name,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** @var 'open'|'closed' */
            'status' => $open ? 'open' : 'closed',
            /** Kullanılan kredi tutarı, ondalık metin. */
            'principal' => Money::decimal($this->principal_minor, $c),
            /** Aylık taksit; ara ödeme düşürebilir. */
            'installment' => Money::decimal($this->installment_minor, $c),
            /** Son taksit diğerlerinden küçük olabilir. */
            'last_installment' => Money::decimal($this->last_installment_minor, $c),
            /** Bütün kredideki taksit sayısı; ara ödeme kısaltabilir. */
            'installment_count' => $this->totalCount(),
            'paid_count' => $this->paid_earlier + $this->paid_count,
            /** Kalan anapara; bitmiş kredide "0.00". */
            'remaining' => Money::decimal($this->remaining(), $c),
            /** Kalan taksitlerle ödenecek faiz ve vergi. */
            'remaining_interest' => Money::decimal($open ? $schedule->interestAfter($this->paid_count) : 0, $c),
            /** Tutar ve taksitten bulunan aylık oran, yüzde ("4.25"). */
            'monthly_rate' => DecimalText::fromScaled($schedule->basisPoints(), 2),
            'opened_on' => $this->opened_on->format('Y-m-d'),
            'first_due_on' => $this->first_due_on->format('Y-m-d'),
            /** Sıradaki taksitin günü; bitmiş kredide null. */
            'next_due_on' => $this->next_due_on?->format('Y-m-d'),
            /** Son taksitin ya da kapanışın günü. */
            'ends_on' => $this->endsOn()->format('Y-m-d'),
            'closed_on' => $this->closed_on?->format('Y-m-d'),
            /**
             * Kredi parası bir hesaba girdiyse transferi.
             *
             * @var int|null
             */
            'transfer_id' => $this->transfer_id,
            /** Yazılmış ödemeler, en yeniden eskiye. */
            'payments' => $this->whenLoaded('payments', fn () => LoanPaymentResource::collection(
                $this->payments->reverse()->values()->map(fn (LoanPayment $p) => ['payment' => $p, 'currency' => $c]),
            )),
            /** Henüz yazılmamış taksitler, sırayla. */
            'upcoming' => $this->whenLoaded('payments', fn () => LoanInstallmentResource::collection($this->upcomingRows())),
            /** Son kayıt ara ödeme ya da erken kapamaysa geri alınabilir. */
            'can_undo' => $this->whenLoaded('payments', fn (): bool => $this->payments->last()?->plan_before !== null),
        ];
    }

    /** @return list<array{number: int, due_on: string, amount_minor: int, principal_minor: int, interest_minor: int, left_minor: int, currency: string}> */
    private function upcomingRows(): array
    {
        $schedule = $this->schedule();
        $rows = [];
        foreach ($this->pending() as $i => $item) {
            $n = $this->paid_count + 1 + $i;
            $part = $schedule->payment($n);
            $rows[] = [
                'number' => $item['number'], 'due_on' => $item['date']->toDateString(), 'amount_minor' => $part['amount'],
                'principal_minor' => $part['principal'], 'interest_minor' => $part['interest'], 'left_minor' => $schedule->balance($n),
                'currency' => (string) $this->currency,
            ];
        }

        return $rows;
    }
}
