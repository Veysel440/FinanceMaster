/** İlk kullanımın adımları (WelcomeController::STEPS). */
export const STEPS = ["currency", "account", "entry", "budget"] as const;
export type Step = (typeof STEPS)[number];

/**
 * Bir adım ancak kaydı gerçekten varsa tamamdır (WelcomeController::progress). Hesabı olan birimini seçmiş sayılır.
 * `saved`: bu açılışta kaydedilenler; liste sunucudan yenilenene kadar da işaretli görünsün.
 */
export function stepsDone({ saved, accounts, hasEntry, hasBudget }: { saved: readonly Step[]; accounts: number; hasEntry: boolean; hasBudget: boolean }): Record<Step, boolean> {
    const recorded = { currency: accounts > 0, account: accounts > 0, entry: hasEntry, budget: hasBudget };
    for (const step of saved) recorded[step] = true;
    return recorded;
}

/** Sıradaki adım; son adımdan sonra null. */
export const nextStep = (step: Step): Step | null => STEPS[STEPS.indexOf(step) + 1] ?? null;
