/** Gider sınıfları; sunucudaki ExpenseClass ile aynı. */
export const EXPENSE_CLASSES = ["mandatory_fixed", "mandatory_variable", "optional_fixed", "optional_variable"] as const;
export type ExpenseClass = (typeof EXPENSE_CLASSES)[number];

/** Özetin satırları; sunucudaki SpendingProfile::groups ile aynı. */
export const EXPENSE_GROUPS = ["mandatory", "optional", "fixed", "variable", "unclassified"] as const;
