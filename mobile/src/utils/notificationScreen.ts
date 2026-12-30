const SCREENS = {
    "/budgets": "/butceler",
    "/calendar": "/takvim",
    "/cashflow": "/nakit-akisi",
    "/categories": "/kategoriler",
    "/debts": "/borclar",
    "/emergency-fund": "/acil-fon",
    "/expense-classes": "/gider-siniflari",
    "/goals": "/hedefler",
    "/inflation": "/enflasyon",
    "/recurring": "/duzenli",
    "/reports": "/raporlar",
    "/rules": "/kurallar",
    "/scenarios": "/senaryolar",
    "/spending-plan": "/harcama-plani",
    "/subscriptions": "/abonelikler",
    "/transactions": "/islemler",
} as const;

/** Bildirimin ya da içgörünün web adresini telefondaki ekrana çevirir; karşılığı olmayan adres null döner. */
export function notificationScreen(url: string | null) {
    const path = (url ?? "").replace(/[?#].*$/, "");
    const project = /^\/projects\/(\d+)$/.exec(path)?.[1];
    if (project !== undefined) return { pathname: "/proje", params: { id: project } } as const;
    return Object.hasOwn(SCREENS, path) ? { pathname: SCREENS[path as keyof typeof SCREENS] } : null;
}
