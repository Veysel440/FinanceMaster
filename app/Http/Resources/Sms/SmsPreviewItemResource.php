<?php

namespace App\Http\Resources\Sms;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir SMS'in önizlemesi (ADR 0021). Reddedilen (doğrulama kodu, okunamayan)
 * SMS'te içerikten hiçbir alan dönmez; yalnızca durum ve neden.
 *
 * @property array<string, mixed> $resource
 */
class SmsPreviewItemResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            /** İstekteki sırası. */
            'index' => (int) $r['index'],
            /**
             * ready: kaydedilebilir; needs_input: eksik alan var (`missing`); duplicate: zaten kaydedildi;
             * ignored: işlem değil; rejected: okunamadı ya da doğrulama kodu.
             *
             * @var 'ready'|'needs_input'|'duplicate'|'ignored'|'rejected'
             */
            'status' => $r['status'],
            /**
             * Durumun nedeni: rejected → invalid_text, too_long, empty, otp; ignored → declined, info, card_payment,
             * cash_withdrawal, reversal_unmatched, reversal_installment; duplicate → recorded, batch.
             *
             * @var string|null
             */
            'reason' => $r['reason'] ?? null,
            /** @var 'purchase'|'refund'|'incoming'|'outgoing'|'reversal'|'declined'|'otp'|'info'|'card_payment'|'cash_withdrawal'|'unknown'|null */
            'class' => $r['class'] ?? null,
            /** @var 'record'|'installment'|'reverse'|null */
            'action' => $r['action'] ?? null,
            /** @var list<'account'|'category'|'type'|'amount'|'currency'> */
            'missing' => $r['missing'] ?? [],
            /** @var 'income'|'expense'|null */
            'type' => $r['type'] ?? null,
            /** Seçilen tutar, ondalık metin. */
            'amount' => $r['amount'] ?? null,
            /** Seçilen tutarın para birimi; hesabınkinden farklıysa `missing` içinde `currency` olur. */
            'currency' => $r['currency'] ?? null,
            /** @var int|null */
            'amount_index' => $r['amount_index'] ?? null,
            /** @var list<array{index: int, amount: string, currency: string, excluded: bool}> SMS'teki bütün tutarlar; `excluded`: bakiye, limit gibi. */
            'amounts' => $r['amounts'] ?? [],
            /** @var int|null */
            'account_id' => $r['account_id'] ?? null,
            /** @var 'card'|'single'|'last_used'|'ambiguous'|null Hesap nasıl seçildi. */
            'account_match' => $r['account_match'] ?? null,
            /** SMS'teki kartın son dört hanesi. */
            'card_last_four' => $r['card_last_four'] ?? null,
            /** @var int|null */
            'category_id' => $r['category_id'] ?? null,
            /** @var int|null Uyan kuralın ya da karşılanan düzenli ödemenin projesi. */
            'project_id' => $r['project_id'] ?? null,
            /** @var 'rule'|'history'|'fallback'|null */
            'category_source' => $r['category_source'] ?? null,
            /** @var int|null */
            'rule_id' => $r['rule_id'] ?? null,
            'description' => $r['description'] ?? null,
            /** Kural açıklamayı değiştirdiyse SMS'teki işyeri adı. */
            'original_description' => $r['original_description'] ?? null,
            /** @var list<array{index: int, text: string}> İşyeri adı adayları. */
            'merchants' => $r['merchants'] ?? [],
            /** @var int|null */
            'merchant_group' => $r['merchant_group'] ?? null,
            /** Y-m-d. */
            'date' => $r['date'] ?? null,
            /** SMS'te tarih yoktu ya da geçersizdi; bugün varsayıldı. */
            'date_guessed' => (bool) ($r['date_guessed'] ?? false),
            /** @var int|null */
            'installment_count' => $r['installment_count'] ?? null,
            /** Aynı hesapta aynı tür ve tutarda ±1 gün içinde kayıt ya da düzenli kuralın yazdığı, bu SMS'e uyan kayıt var. */
            'possible_duplicate' => (bool) ($r['possible_duplicate'] ?? false),
            /** @var array{transaction_id: int, date: string, description: string|null, amount: string}|null Düzenli kuralın yazdığı kayıt SMS'te farklı tutarla geldi (ör. zam). Kullanıcı seçer: tutarı düzelt (`action: correct`) ya da ayrı işlem yaz (`record`). */
            'recurring' => $r['recurring'] ?? null,
            /** @var array{rule_id: int, date: string, description: string|null, amount: string, amount_varies: bool}|null SMS, henüz yazılmamış bir düzenli ödemeyi karşılıyor. `recurring_rule_id` ve `recurring_occurrence_on` ile kaydedilirse o tekrar kapanır. */
            'expected' => $r['expected'] ?? null,
            /** @var array{transaction_id: int, date: string, description: string|null, amount: string}|null İptal edilen harcama. */
            'reversal_of' => $r['reversal_of'] ?? null,
            /** @var int|null İptal taksitli alışverişe ait: bu taksit planı (`reason: reversal_installment`). */
            'installment_plan_id' => $r['installment_plan_id'] ?? null,
            /** @var array{class: float, amount: float, merchant: float}|null Alan başına güven (0–1). */
            'confidence' => $r['confidence'] ?? null,
            /** Öğrenilmiş kalıpla okundu. */
            'from_pattern' => (bool) ($r['from_pattern'] ?? false),
        ];
    }
}
