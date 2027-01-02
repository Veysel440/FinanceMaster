<?php

namespace App\Exceptions;

/** Zekât sayfasından yazılan gider oradan yönetilir: tutarı, tarihi, türü, hesabı elle değişmez, tek başına silinmez. */
class ZakatManaged extends DomainConflict
{
    public function __construct()
    {
        parent::__construct(
            'zakat_managed',
            __('Bu gider Zekât sayfasından yazıldı; tutar, tarih ve hesap oradan yönetilir. Zekât sayfasındaki kaydı silersen bu gider de silinir.'),
        );
    }
}
