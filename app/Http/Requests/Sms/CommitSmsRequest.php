<?php

namespace App\Http\Requests\Sms;

use App\Http\Requests\Concerns\MoneyRules;
use App\Services\Sms\SmsPreview;
use App\Services\Sms\SmsText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommitSmsRequest extends FormRequest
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
        $latest = SmsPreview::today()->addDays(SmsPreview::FUTURE_DAYS)->toDateString();

        return [
            /** Önizlemenin `as_of` değeri; önizlemeden sonra eklenen aynı kayıtları yakalar. */
            'as_of' => ['sometimes', 'nullable', 'integer', 'min:0'],
            /** Önizlemede onaylanan kalemler; tamamı tek işlemde yazılır ya da hiçbiri yazılmaz. */
            'items' => ['required', 'array', 'min:1', 'max:'.PreviewSmsRequest::MAX_MESSAGES],
            /** SMS'in kendisi: sunucuda yeniden çözümlenir, saklanmaz (yalnızca izi). */
            'items.*.message' => ['required', 'string', 'max:'.SmsText::MAX_LENGTH],
            /** record: işlem; installment: kredi kartında taksit planı; reverse: iptal edilen harcamanın eksi tutarlı ters kaydını yaz; correct: düzenli kuralın yazdığı kaydın tutarını SMS'tekiyle düzelt. */
            'items.*.action' => ['required', 'in:record,installment,reverse,correct'],
            /** Tutarı düzeltilecek kayıt (önizlemedeki `recurring.transaction_id`). */
            'items.*.transaction_id' => ['required_if:items.*.action,correct', 'nullable', 'integer', 'min:1', 'distinct'],
            /** SMS beklenen bir ödemeyi karşılıyor (önizlemedeki `expected.rule_id` ve `expected.date`): işlem o tekrar olarak yazılır, kural ikincisini yazmaz. */
            'items.*.recurring_rule_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'prohibited_unless:items.*.action,record'],
            'items.*.recurring_occurrence_on' => ['required_with:items.*.recurring_rule_id', 'nullable', 'date_format:Y-m-d'],
            'items.*.account_id' => ['required', 'integer', $this->ownActiveAccount()],
            'items.*.category_id' => ['required_unless:items.*.action,reverse,correct', 'nullable', 'integer', Rule::exists('categories', 'id')->where(function ($query) {
                $query->where('user_id', $this->user()->id)->orWhere('is_default', true);
            })],
            /** Bağlanacak proje (yalnızca `record`). Gönderilmezse karşılanan düzenli ödemenin projesi geçer; null bağlamaz. */
            'items.*.project_id' => ['sometimes', 'nullable', 'integer', 'prohibited_unless:items.*.action,record', Rule::exists('projects', 'id')->where('user_id', $this->user()->id)],
            'items.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$latest],
            /** Verilmezse SMS'in sınıfından (harcama → gider, gelen para → gelir). */
            'items.*.type' => ['sometimes', 'nullable', 'in:income,expense'],
            /** Elle tutar (hesabın biriminde). Verilmezse SMS'teki tutar kullanılır. */
            'items.*.amount' => ['sometimes', 'nullable', ...array_slice($this->positiveAmount(), 1)],
            /** SMS'teki tutarlardan hangisi (önizlemedeki `amounts` sırası). */
            'items.*.amount_index' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:49'],
            /** SMS'teki işyeri adaylarından hangisi (önizlemedeki `merchants` sırası). */
            'items.*.merchant_group' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'items.*.description' => ['sometimes', 'nullable', 'string', 'max:255', self::NO_CONTROL],
            /** İptalde geri alınacak harcama (önizlemedeki `reversal_of.transaction_id`); verilmezse sunucu yeniden arar. */
            'items.*.reversal_of' => ['sometimes', 'nullable', 'integer', 'min:1', 'prohibited_unless:items.*.action,reverse'],
            /** Taksit sayısı; verilmezse SMS'teki. */
            'items.*.installment_count' => ['sometimes', 'nullable', 'integer', 'min:2', 'max:36'],
        ];
    }
}
