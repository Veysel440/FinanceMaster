<?php

namespace App\Exceptions;

/** Kredi faizi krediden yönetilir: tutarı, tarihi, türü, hesabı elle değişmez, tek başına silinmez. */
class LoanManaged extends DomainConflict
{
    public function __construct()
    {
        parent::__construct(
            'loan_managed',
            __('Bu işlem bir krediye ait; tutar, tarih ve hesap krediden yönetilir. Borçlar sayfasından krediyi düzenleyebilir ya da silebilirsin.'),
        );
    }
}
