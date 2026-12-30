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
    "/profile": "/profil",
    "/rates": "/kurlar",
    "/recurring": "/duzenli",
    "/reports": "/raporlar",
    "/rules": "/kurallar",
    "/scenarios": "/senaryolar",
    "/settings": "/tercihler",
    "/spending-plan": "/harcama-plani",
    "/stocks": "/hisseler",
    "/subscriptions": "/abonelikler",
    "/transactions": "/islemler",
    "/year-review": "/yil-ozeti",
} as const;

/** Bildirimin ya da içgörünün web adresini telefondaki ekrana çevirir; karşılığı olmayan adres null döner. */
export function notificationScreen(url: string | null) {
    const path = (url ?? "").replace(/[?#].*$/, "");
    const project = /^\/projects\/(\d+)$/.exec(path)?.[1];
    if (project !== undefined) return { pathname: "/proje", params: { id: project } } as const;
    return Object.hasOwn(SCREENS, path) ? { pathname: SCREENS[path as keyof typeof SCREENS] } : null;
}
