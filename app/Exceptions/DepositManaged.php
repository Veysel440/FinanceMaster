<?php

namespace App\Exceptions;

/** Vadeli hesabın getirisi oradan yönetilir: tutarı, tarihi, türü, hesabı elle değişmez, tek başına silinmez. */
class DepositManaged extends DomainConflict
{
    public function __construct()
    {
        parent::__construct(
            'deposit_managed',
            __('Bu işlem bir vadeli hesabın getirisi; tutar, tarih ve hesap oradan yönetilir. Vadeli hesap sayfasından hesabı yeniden açabilir ya da silebilirsin.'),
        );
    }
}
