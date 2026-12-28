<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** İşlem listesi filtreleri. Hepsi isteğe bağlıdır ve birlikte kullanılabilir. */
class IndexTransactionRequest extends FormRequest
{
    /** Adres parametresi => API filtre adı; sıra önemli ("to", "from"a bakar). */
    private const ADDRESS = ['q' => 'q', 'type' => 'type', 'from' => 'from', 'to' => 'to', 'hesap' => 'account_id', 'kategori' => 'category_id', 'proje' => 'project_id'];

    /**
     * Sayfa adresindeki filtreler. Her biri API'nin kuralıyla tek tek denetlenir;
     * geçmeyen düşer, diğerleri çalışmaya devam eder.
     *
     * @return array{type?: string, category_id?: string, account_id?: string, project_id?: string, q?: string, from?: string, to?: string}
     */
    public static function fromAddress(Request $request): array
    {
        $rules = (new self)->rules();
        $valid = [];
        foreach (self::ADDRESS as $param => $key) {
            $value = $request->query($param);
            if (! is_string($value) || ($value = trim($value)) === '') {
                continue;
            }
            if (Validator::make([$key => $value] + $valid, [$key => $rules[$key]])->passes()) {
                $valid[$key] = $value;
            }
        }

        return $valid;
    }

    public function authorize(): bool
    {
        return auth()->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'in:income,expense'],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            /** 1: yalnızca projeye bağlanabilecek, projesi olmayan işlemler. */
            'without_project' => ['nullable', 'boolean'],
            /** Açıklamada ya da kategori adında geçen metin. */
            'q' => ['nullable', 'string', 'max:100'],
            /** Bu tarihten itibaren (dahil), YYYY-MM-DD. */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /** Bu tarihe kadar (dahil), YYYY-MM-DD. */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** Sayfadaki kayıt sayısı; verilmezse 10. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
