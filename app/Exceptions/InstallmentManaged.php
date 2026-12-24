<?php

namespace App\Exceptions;

/** Taksit işlemi plandan yönetilir: tutarı, tarihi, türü, hesabı elle değişmez, tek başına silinmez. */
class InstallmentManaged extends DomainConflict
{
    public function __construct()
    {
        parent::__construct(
            'installment_managed',
            __('Bu işlem bir taksit planına ait; tutar, tarih ve hesap plandan yönetilir. Planı iptal edebilir ya da silebilirsin.'),
        );
    }
}
