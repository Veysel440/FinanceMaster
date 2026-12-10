<?php

namespace App\Http\Requests\Transaction;

use App\Services\Export\TransactionExporter;

/** İşlem listesini dışa aktarma: listeyle aynı filtreler ve dosya biçimi. */
class ExportTransactionRequest extends IndexTransactionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            /** Dosya biçimi: `csv` ya da `xlsx` (Excel). */
            'format' => ['required', 'in:'.implode(',', TransactionExporter::FORMATS)],
        ];
    }
}
