<?php

namespace App\Http\Requests\Transaction;

use App\Services\Export\TransactionExporter;
use Illuminate\Support\Arr;

/** İşlem listesini dışa aktarma: listeyle aynı filtreler ve dosya biçimi. */
class ExportTransactionRequest extends IndexTransactionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), 'per_page'),
            /** Dosya biçimi: `csv` ya da `xlsx` (Excel). */
            'format' => ['required', 'in:'.implode(',', TransactionExporter::FORMATS)],
        ];
    }
}
