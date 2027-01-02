<?php

namespace App\Http\Resources\Transaction;

use App\Domain\Money\Money;
use App\Models\Transaction;
use App\Models\TransactionSplit;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
class TransactionResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'account' => $this->account?->name,
            'category' => $this->category ? $this->category->name : null,
            'category_id' => $this->category_id,
            /**
             * Yalnızca bu işleme verilen gider sınıfı; boşsa kategorinin sınıfı geçerlidir.
             *
             * @var 'mandatory_fixed'|'mandatory_variable'|'optional_fixed'|'optional_variable'|null
             */
            'expense_class' => $this->expense_class,
            /** @var 'income'|'expense' */
            'type' => $this->type,
            /** Ondalık metin ("150.50"), hesabın para biriminde. Yalnızca ters kayıtta eksidir ("-150.50"). */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'date' => $this->date->format('Y-m-d'),
            /**
             * Başka kategorilere ayrılan paylar; kalan tutar `category_id` kategorisinindir. Bölünmemişse boş.
             *
             * @var list<array{category_id: int, category: string|null, amount: string}>
             */
            'splits' => $this->splits->map(fn (TransactionSplit $s) => [
                'category_id' => $s->category_id,
                'category' => $s->category?->name,
                'amount' => Money::ofMinor($s->amount_minor, $this->amount->currency)->toDecimal(),
            ])->all(),
            'description' => $this->description,
            /**
             * Kredi kartı taksitiyse taksit planı; değilse null.
             *
             * @var int|null
             */
            'installment_plan_id' => $this->installment_plan_id,
            /**
             * Kaçıncı taksit (1'den başlar); taksit değilse null.
             *
             * @var int|null
             */
            'installment_number' => $this->installment_number,
            /**
             * Kredi faiziyse kredi; değilse null. Tutarı ve tarihi krediden yönetilir (ADR 0043).
             *
             * @var int|null
             */
            'loan_id' => $this->loan_id,
            /**
             * Vadeli hesabın getirisiyse vadeli hesap; değilse null. Tutarı ve tarihi oradan yönetilir (ADR 0096).
             *
             * @var int|null
             */
            'term_deposit_id' => $this->term_deposit_id,
            /**
             * Zekât sayfasından yazılan giderse oradaki kayıt; değilse null. Tutarı ve tarihi oradan yönetilir (ADR 0103).
             *
             * @var int|null
             */
            'zakat_payment_id' => $this->zakat_payment_id,
            /**
             * İşlemin ait olduğu proje; yoksa null (ADR 0066).
             *
             * @var int|null
             */
            'project_id' => $this->project_id,
            /**
             * Yakıt alışıysa aracı, göstergedeki kilometre ve litre; değilse null (ADR 0090).
             *
             * @var array{vehicle_id: int, km: int, litres: string, full: bool}|null
             */
            'fuel' => $this->fuel === null ? null : ['vehicle_id' => $this->fuel->vehicle_id, 'km' => $this->fuel->odometer_km, 'litres' => $this->fuel->litres(), 'full' => $this->fuel->is_full],
            /** Bu harcamanın geri alınmış (iade ya da iptal) tutarı; yoksa "0.00". */
            'refunded_amount' => Money::ofMinor($this->reversedMinor(), $this->amount->currency)->toDecimal(),
            /** İadenin ya da banka iptalinin ters kaydı mı? Tutarı eksi bir giderdir; toplanınca asıl harcamayı götürür (ADR 0071). */
            'is_reversal' => $this->isReversal(),
            /**
             * Ters kayıtsa geri aldığı işlem; değilse null.
             *
             * @var int|null
             */
            'reverses_transaction_id' => $this->reverses_transaction_id,
        ];
    }
}
