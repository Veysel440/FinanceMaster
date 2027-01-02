<?php

namespace App\Actions\Transactions;

/** İşlemin neden silindiği; denetim kaydına yazılır (ADR 0071). Banka iptali silme değildir, ters kayıttır. */
enum DeletionReason: string
{
    /** Kullanıcı yanlış girdiği kaydı sildi. */
    case Manual = 'manual';

    /** Taksit planı silindi. */
    case InstallmentPlan = 'installment_plan';

    /** Kredi ya da kredi ödemesi silindi. */
    case Loan = 'loan';

    /** Vadeli hesap silindi ya da kapanışı geri alındı. */
    case Deposit = 'deposit';

    /** Verilen zekât, fitre ya da sadaka kaydı silindi. */
    case Zakat = 'zakat';
}
