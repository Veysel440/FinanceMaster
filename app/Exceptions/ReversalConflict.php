<?php

namespace App\Exceptions;

/** Ters kaydın kurallarına uymayan istek (ADR 0071). */
class ReversalConflict extends DomainConflict
{
    /** Ters kayıt asıl işlemi izler; tek başına düzenlenmez, yalnızca silinir. */
    public static function managed(): self
    {
        return new self('reversal_managed', __('Bu bir iptal kaydı; bilgileri asıl işlemden gelir. Yanlışsa silebilirsin.'));
    }

    public static function hasReversal(): self
    {
        return new self('transaction_reversed', __('Bu işlemin iptal kaydı var; tutarı, tarihi, türü ve hesabı değişmez, işlem silinmez. Önce iptal kaydını sil.'));
    }

    public static function notReversible(): self
    {
        return new self('not_reversible', __('Bu işlem iptal edilemez; yalnızca harcamalar iptal edilebilir.'));
    }

    public static function exceedsRemaining(): self
    {
        return new self('reversal_exceeds_amount', __('İptal tutarı, işlemin henüz iptal edilmemiş tutarını aşamaz.'));
    }

    public static function beforeOriginal(): self
    {
        return new self('reversal_before_original', __('İptal tarihi işlem tarihinden önce olamaz.'));
    }
}
