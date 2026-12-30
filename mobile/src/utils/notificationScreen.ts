const SCREENS = {
    "/budgets": "/butceler",
    "/calendar": "/takvim",
    "/cashflow": "/nakit-akisi",
    "/debts": "/borclar",
    "/emergency-fund": "/acil-fon",
    "/goals": "/hedefler",
    "/inflation": "/enflasyon",
    "/recurring": "/duzenli",
    "/reports": "/raporlar",
    "/scenarios": "/senaryolar",
    "/spending-plan": "/harcama-plani",
    "/transactions": "/islemler",
} as const;

/** Bildirimin ya da içgörünün web adresini telefondaki ekrana çevirir; karşılığı olmayan adres null döner. */
export function notificationScreen(url: string | null) {
    const path = (url ?? "").replace(/[?#].*$/, "");
    const project = /^\/projects\/(\d+)$/.exec(path)?.[1];
    if (project !== undefined) return { pathname: "/proje", params: { id: project } } as const;
    return Object.hasOwn(SCREENS, path) ? { pathname: SCREENS[path as keyof typeof SCREENS] } : null;
}
