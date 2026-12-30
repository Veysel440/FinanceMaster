/** Dönem başlangıcı tatile gelirse; sunucudaki BudgetPeriods::SHIFTS ile aynı. */
export const PERIOD_SHIFTS = ["none", "before", "after"] as const;

/** Yeni dönemin başlamasına kalan gün; bugün dahil (BudgetPeriod::daysUntilNext). */
export const daysUntilNext = (today: string, end: string) => Math.round((Date.parse(end) - Date.parse(today)) / 86_400_000) + 1;
