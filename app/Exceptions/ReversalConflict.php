<?php

namespace App\Exceptions;

/** Ters kaydın kurallarına uymayan istek (ADR 0071). */
class ReversalConflict extends DomainConflict
{
    /** Ters kayıt asıl işlemi izler; tek başına düzenlenmez, yalnızca silinir. */
    public static function managed(): self
    {
        return new self('reversal_managed', __('Bu bir iade ya da iptal kaydı; bilgileri asıl işlemden gelir. Yanlışsa silebilirsin.'));
    }

    public static function hasReversal(): self
    {
        return new self('transaction_reversed', __('Bu işlemin iade ya da iptal kaydı var; tutarı, tarihi, türü ve hesabı değişmez, işlem silinmez. Önce o kaydı sil.'));
    }

    public static function notReversible(): self
    {
        return new self('not_reversible', __('Yalnızca harcamalar iade ya da iptal edilebilir.'));
    }

    public static function exceedsRemaining(): self
    {
        return new self('reversal_exceeds_amount', __('Tutar, işlemin henüz iade ya da iptal edilmemiş bölümünü aşamaz.'));
    }

    public static function tooMany(int $max): self
    {
        return new self('too_many_reversals', __('Bir harcamaya en çok :max iade ya da iptal bağlanabilir.', ['max' => $max]));
    }

    public static function beforeOriginal(): self
    {
        return new self('reversal_before_original', __('İade ya da iptal tarihi işlem tarihinden önce olamaz.'));
    }

    public static function notARefund(): self
    {
        return new self('income_not_a_refund', __('Bu gelir bu harcamanın iadesi olamaz: aynı hesapta, düzenli olmayan bir gelir olmalı.'));
    }
}
