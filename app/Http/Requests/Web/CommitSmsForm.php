<?php

namespace App\Http\Requests\Web;

use App\Http\Controllers\Web\SmsController;
use App\Http\Requests\Sms\CommitSmsRequest;
use App\Http\Support\AmountInput;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Web SMS kaydı. Formdaki her SMS satırı `sms[i]` altında gelir; yalnızca
 * "Kaydet" işaretli olanlar API kurallarıyla (CommitSmsRequest) doğrulanır.
 * Hata olursa SMS'ler yönlendirmeyle oturuma konmaz: önizleme aynı yanıtta
 * hatalarla yeniden çizilir (SMS metni sunucuda hiçbir yerde saklanmaz).
 */
class CommitSmsForm extends CommitSmsRequest
{
    /** @var list<int> Doğrulanan kalemin formdaki sırası. */
    public array $origin = [];

    protected function prepareForValidation(): void
    {
        $items = [];
        $this->origin = [];
        $rows = array_map(
            fn (mixed $row) => is_array($row) && array_key_exists('message', $row) ? [...$row, 'message' => SmsController::unseal($row['message'])] : $row,
            (array) $this->input('sms', []),
        );
        $this->merge(['sms' => $rows]); // redraw() da açık metni okur.
        foreach ($rows as $i => $row) {
            if (! is_array($row) || ! filter_var($row['include'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            // Düzenli kayıtla eşleşen SMS'te seçim zorunludur: varsayılan yok, seçilmezse kural hatası döner.
            $action = $row['action'] ?? (isset($row['transaction_id']) ? null : 'record');
            if ($action === 'skip') {
                continue;
            }
            $item = [
                'message' => $row['message'] ?? null,
                'action' => $action,
                'account_id' => $row['account_id'] ?? null,
                'category_id' => ($row['category_id'] ?? '') === '' ? null : $row['category_id'],
                'date' => $row['date'] ?? null,
            ];
            if ($action === 'correct') {
                $item['transaction_id'] = $row['transaction_id'] ?? null;
            }
            if ($action === 'record' && filter_var($row['link'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $item['recurring_rule_id'] = $row['recurring_rule_id'] ?? null;
                $item['recurring_occurrence_on'] = $row['recurring_occurrence_on'] ?? null;
            }
            if ($action === 'record' && array_key_exists('project_id', $row)) {
                $item['project_id'] = ($row['project_id'] ?? '') === '' ? null : $row['project_id'];
            }
            if ($action === 'reverse') {
                if (($row['reversal_of'] ?? '') !== '') {
                    $item['reversal_of'] = $row['reversal_of'];
                }
            } else {
                $manual = trim((string) ($row['amount'] ?? ''));
                $item['type'] = ($row['type'] ?? '') === '' ? null : $row['type'];
                if ($manual !== '') {
                    $item['amount'] = AmountInput::normalize($manual);
                } elseif (($row['amount_index'] ?? '') !== '') {
                    $item['amount_index'] = $row['amount_index'];
                }
                if (($row['merchant_group'] ?? '') !== '') {
                    $item['merchant_group'] = $row['merchant_group'];
                }
                $description = trim((string) ($row['description'] ?? ''));
                $item['description'] = $description === '' ? null : $description;
            }
            $items[] = $item;
            $this->origin[] = (int) $i;
        }
        $this->merge(['items' => $items]);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            app(SmsController::class)->redraw($this, $this->input('items') === []
                ? ['form' => [trans_choice('sms.summary.selected', 0, ['count' => 0])]]
                : $validator->errors()->toArray()),
        );
    }
}
