<?php

namespace App\Http\Requests\Import;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

class PreviewImportRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $column = ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'];

        return [
            'account_id' => ['required', 'integer', $this->ownActiveAccount()],
            /** CSV (noktalı virgül, virgül ya da sekme ayraçlı, en fazla 2 MB), Excel (.xlsx, ilk görünür sayfa) ya da PDF ekstre (en fazla 4 MB, 50 sayfa; sunucunun yükleme sınırı). Biçim içerikten anlaşılır. */
            'file' => ['required', 'file', 'max:4096', 'mimetypes:text/plain,text/csv,application/csv,text/x-csv,application/vnd.ms-excel,text/tab-separated-values,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/x-zip-compressed,application/octet-stream,application/x-ole-storage,application/CDFV2'],
            /** Sütun eşlemesi (0'dan başlayan sütun sırası). Verilmezse başlıktan tahmin edilir. */
            'date_column' => $column,
            'description_column' => $column,
            'amount_column' => $column,
            'debit_column' => $column,
            'credit_column' => $column,
            /** Kredi kartı ekstresi gibi harcamaların artı yazıldığı dosyalar için işaretleri çevirir. */
            'invert' => ['sometimes', 'boolean'],
        ];
    }
}
