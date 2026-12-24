<?php

namespace App\Http\Requests\Import;

use App\Http\Requests\Concerns\MoneyRules;
use App\Services\Import\StatementParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreImportRequest extends FormRequest
{
    use MoneyRules;

    /** Satır sonu ve görünmez kontrol karakterleri reddedilir. */
    public const NO_CONTROL = 'not_regex:/[\x00-\x1F\x7F]/u';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', $this->ownActiveAccount()],
            /** Önizlemede onaylanan satırlar; tamamı tek işlemde yazılır ya da hiçbiri yazılmaz. `recurring_updates` doluysa boş olabilir. */
            'rows' => ['required_without:recurring_updates', 'array', 'max:'.StatementParser::MAX_ROWS],
            'rows.*.date' => ['required', 'date_format:Y-m-d'],
            'rows.*.type' => ['required', 'in:income,expense'],
            'rows.*.amount' => $this->positiveAmount(),
            'rows.*.description' => ['nullable', 'string', 'max:255'],
            'rows.*.category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where(function ($query) {
                $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
            })],
            /** Bağlanacak proje. Gönderilmezse karşılanan düzenli ödemenin projesi geçer; null bağlamaz. */
            'rows.*.project_id' => ['sometimes', 'nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $this->user()->id)],
            /** Satır beklenen bir ödemeyi karşılıyor (önizlemedeki `expected.rule_id` ve `expected.date`): işlem o tekrar olarak yazılır, kural ikincisini yazmaz. */
            'rows.*.recurring_rule_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'rows.*.recurring_occurrence_on' => ['required_with:rows.*.recurring_rule_id', 'nullable', 'date_format:Y-m-d'],
            /** Önizlemede `recurring` dolu gelen satırlardan, kaydın tutarını bankadakiyle düzeltmek istenenler; bu satırlar `rows` içinde gönderilmez. */
            'recurring_updates' => ['sometimes', 'array', 'max:'.StatementParser::MAX_ROWS],
            /** Önizlemedeki `recurring.transaction_id`. */
            'recurring_updates.*.transaction_id' => ['required', 'integer', 'min:1', 'distinct'],
            /** Bankadaki tutar. */
            'recurring_updates.*.amount' => $this->positiveAmount(),
            /** Önizlemenin `as_of` değeri; önizlemeden sonra eklenen aynı kayıtları yakalar. */
            'as_of' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,18}-\d{1,18}$/'],
            /** Kullanılan sütun eşlemesi; verilirse şablon olarak öğrenilir, aynı bankanın sonraki dosyası bununla açılır. */
            'template' => ['sometimes', 'array:headers,mapping,name'],
            /** Önizlemedeki başlık satırı. */
            'template.headers' => ['required_with:template', 'array', 'min:2', 'max:'.StatementParser::MAX_COLUMNS],
            'template.headers.*' => ['present', 'nullable', 'string', 'max:'.StatementParser::MAX_HEADER_LENGTH, self::NO_CONTROL],
            'template.mapping' => ['required_with:template', 'array:date_column,description_column,amount_column,debit_column,credit_column,invert'],
            'template.mapping.date_column' => ['required_with:template', 'integer', 'min:0', 'max:'.(StatementParser::MAX_COLUMNS - 1)],
            'template.mapping.description_column' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.(StatementParser::MAX_COLUMNS - 1)],
            'template.mapping.amount_column' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.(StatementParser::MAX_COLUMNS - 1)],
            'template.mapping.debit_column' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.(StatementParser::MAX_COLUMNS - 1)],
            'template.mapping.credit_column' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.(StatementParser::MAX_COLUMNS - 1)],
            'template.mapping.invert' => ['sometimes', 'boolean'],
            /** Şablon adı; verilmezse başlıklardan üretilir. */
            'template.name' => ['sometimes', 'nullable', 'string', 'max:100', self::NO_CONTROL],
        ];
    }
}
