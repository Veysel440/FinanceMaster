<?php

namespace App\View;

/** Kişi adları gizlilik modunda sayfaya yazılmaz (ADR 0043). */
final class DebtText
{
    public static function person(string $name): string
    {
        return Privacy::enabled() ? __('debts.person.hidden') : $name;
    }

    /** Takvim ve nakit akışı kalemi: elden borçta başlık kişi adıdır. */
    public static function planned(string $kind, string $title): string
    {
        return in_array($kind, ['debt', 'receivable'], true) ? self::person($title) : $title;
    }
}
