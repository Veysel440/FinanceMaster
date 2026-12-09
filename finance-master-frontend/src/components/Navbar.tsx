"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
    Bell, BookOpen, CalendarDays, ChartColumn, ChartSpline, CreditCard, FileUp, Landmark, LogOut, Menu, MessageSquareText, PiggyBank, Plus, ReceiptText, Repeat, Settings, Tags, TrendingUp, UserRound, Wallet, Wand2, X,
} from "lucide-react";
import toast from "react-hot-toast";
import { useTranslations } from "next-intl";
import { useAuth } from "../context/AuthContext";
import ProfileAvatar from "./ProfileAvatar";
import { useQuickEntry } from "./QuickEntry";
import PrivacyToggle from "./PrivacyToggle";
import ThemeSwitch from "./ThemeSwitch";

type NavKey = "overview" | "transactions" | "calendar" | "cashflow" | "recurring" | "import" | "sms" | "rules" | "accounts" | "cards" | "budgets" | "goals" | "reports" | "inflation" | "categories" | "notifications" | "settings" | "profile";

type NavLink = { href: string; labelKey: NavKey; Icon: typeof Bell };

const primary: NavLink[] = [
    { href: "/", labelKey: "overview", Icon: BookOpen },
    { href: "/transactions", labelKey: "transactions", Icon: ReceiptText },
    { href: "/calendar", labelKey: "calendar", Icon: CalendarDays },
    { href: "/cashflow", labelKey: "cashflow", Icon: ChartSpline },
    { href: "/recurring", labelKey: "recurring", Icon: Repeat },
    { href: "/accounts", labelKey: "accounts", Icon: Landmark },
    { href: "/cards", labelKey: "cards", Icon: CreditCard },
    { href: "/budgets", labelKey: "budgets", Icon: Wallet },
    { href: "/goals", labelKey: "goals", Icon: PiggyBank },
    { href: "/reports", labelKey: "reports", Icon: ChartColumn },
    { href: "/inflation", labelKey: "inflation", Icon: TrendingUp },
];

const secondary: NavLink[] = [
    { href: "/categories", labelKey: "categories", Icon: Tags },
    { href: "/import", labelKey: "import", Icon: FileUp },
    { href: "/sms", labelKey: "sms", Icon: MessageSquareText },
    { href: "/rules", labelKey: "rules", Icon: Wand2 },
    { href: "/notifications", labelKey: "notifications", Icon: Bell },
    { href: "/settings", labelKey: "settings", Icon: Settings },
];

/** Mobil alt çubukta zaten görünen bölümler; menü sayfasında tekrarlanmaz. */
const BOTTOM_BAR = ["/", "/transactions", "/budgets"];


/** Defter kapağının (sol ray) marka satırı. */
function Brand({ compact = false }: { compact?: boolean }) {
    const t = useTranslations("common");
    return (
        <Link href="/" className="group inline-flex items-baseline gap-2 text-cloth-ink">
            <span className="font-serif text-xl font-semibold tracking-[-0.01em]">{t("brand")}</span>
            {!compact && <span className="sr-only">{t("nav.home")}</span>}
        </Link>
    );
}

function RailLink({ link, current }: { link: NavLink; current: boolean }) {
    const t = useTranslations("common.nav");
    const { href, labelKey, Icon } = link;
    return (
        <li>
            <Link
                href={href}
                aria-current={current ? "page" : undefined}
                className={
                    "relative -mr-px flex items-center gap-3 rounded-l-[4px] py-2 pr-4 pl-3 text-[0.95rem] transition-colors duration-150 " +
                    (current
                        ? "bg-paper font-semibold text-ink"
                        : "text-cloth-muted hover:bg-cloth-2 hover:text-cloth-ink")
                }
            >
                <Icon size={18} aria-hidden className={current ? "text-accent" : ""} />
                {t(labelKey)}
            </Link>
        </li>
    );
}

/**
 * Uygulama kabuğu gezinmesi.
 * Geniş ekranda: cilt bezi renginde sol ray; etkin sayfa kâğıda bağlanan sekme gibi görünür.
 * Mobilde: üstte ince başlık, altta sekme çubuğu ve ortada "Yeni kayıt" düğmesi.
 */
const Navbar: React.FC = () => {
    const { user, logout } = useAuth();
    const router = useRouter();
    const pathname = usePathname();
    const quickEntry = useQuickEntry();
    const t = useTranslations("common.nav");

    // Menü hangi sayfada açıldıysa o sayfada açık kalır; sayfa değişince kendiliğinden kapanır.
    const [sheetPath, setSheetPath] = useState<string | null>(null);
    const sheetOpen = sheetPath === pathname;
    const setSheetOpen = (open: boolean) => setSheetPath(open ? pathname : null);

    useEffect(() => {
        if (!sheetOpen) return;
        const onKey = (e: KeyboardEvent) => e.key === "Escape" && setSheetPath(null);
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [sheetOpen]);

    if (!user) return null;

    const isCurrent = (href: string) => (href === "/" ? pathname === "/" : pathname.startsWith(href));

    const handleLogout = async () => {
        await logout();
        toast.success(t("loggedOut"));
        router.replace("/login");
    };

    return (
        <>
            {/* Geniş ekran: sol ray */}
            <nav
                aria-label={t("mainMenu")}
                className="fixed inset-y-0 left-0 z-30 hidden w-60 flex-col bg-cloth pt-6 pb-4 pl-4 lg:flex"
            >
                <div className="pr-4"><Brand /></div>

                <button
                    type="button"
                    onClick={quickEntry.open}
                    aria-keyshortcuts="N"
                    className="mt-6 mr-4 inline-flex items-center justify-center gap-2 rounded-[3px] bg-accent px-3 py-2 text-sm font-semibold text-accent-ink transition-colors hover:bg-accent-hover"
                >
                    <Plus size={16} aria-hidden /> {t("newEntry")}
                    <kbd className="ml-auto rounded-[2px] border border-accent-ink/40 px-1 text-[0.65rem] font-normal opacity-80" aria-hidden>N</kbd>
                </button>

                <ul className="mt-6 space-y-0.5">
                    {primary.map((l) => <RailLink key={l.href} link={l} current={isCurrent(l.href)} />)}
                </ul>
                <div className="my-4 mr-4 border-t border-cloth-ink/15" />
                <ul className="space-y-0.5">
                    {secondary.map((l) => <RailLink key={l.href} link={l} current={isCurrent(l.href)} />)}
                </ul>

                <div className="mt-auto space-y-4 pr-4">
                    <div className="flex items-center justify-between gap-2">
                        <ThemeSwitch />
                        <PrivacyToggle />
                    </div>
                    <div className="flex items-center gap-3 border-t border-cloth-ink/15 pt-4">
                        <Link href="/profile" className="flex min-w-0 flex-1 items-center gap-3 rounded-[3px] text-cloth-ink hover:text-white">
                            <span className="shrink-0 rounded-full bg-cloth-2 text-cloth-ink">
                                <ProfileAvatar user={user} size={34} />
                            </span>
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-medium">{user.name}</span>
                                <span className={`block text-xs ${isCurrent("/profile") ? "text-accent" : "text-cloth-muted"}`}>{t("profile")}</span>
                            </span>
                        </Link>
                        <button
                            onClick={handleLogout}
                            title={t("logout")}
                            className="rounded-[3px] p-2 text-cloth-muted transition-colors hover:bg-cloth-2 hover:text-cloth-ink"
                        >
                            <LogOut size={17} aria-hidden />
                            <span className="sr-only">{t("logout")}</span>
                        </button>
                    </div>
                </div>
            </nav>

            {/* Mobil: üst başlık */}
            <header className="sticky top-0 z-30 flex items-center justify-between bg-cloth px-4 py-2.5 lg:hidden">
                <Brand compact />
                <span className="flex items-center gap-2">
                <PrivacyToggle />
                <Link href="/profile" aria-label={t("profile")} className="rounded-full bg-cloth-2 text-cloth-ink">
                    <ProfileAvatar user={user} size={32} />
                </Link>
                </span>
            </header>

            {/* Mobil: alt sekme çubuğu */}
            <nav
                aria-label={t("bottomMenu")}
                className="fixed inset-x-0 bottom-0 z-40 border-t border-rule-strong bg-sheet/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
            >
                <ul className="grid grid-cols-5 items-end">
                    {[primary[0], primary[1]].map(({ href, labelKey, Icon }) => (
                        <li key={href}>
                            <Link
                                href={href}
                                aria-current={isCurrent(href) ? "page" : undefined}
                                className={`flex flex-col items-center gap-0.5 py-2 text-[0.7rem] ${isCurrent(href) ? "font-semibold text-ink" : "text-ink-3"}`}
                            >
                                <Icon size={20} aria-hidden className={isCurrent(href) ? "text-accent" : ""} />
                                {labelKey === "overview" ? t("overviewShort") : t(labelKey)}
                            </Link>
                        </li>
                    ))}
                    <li className="flex justify-center">
                        <button
                            type="button"
                            onClick={quickEntry.open}
                            className="-mt-5 mb-1.5 flex h-14 w-14 flex-col items-center justify-center rounded-full bg-accent text-accent-ink shadow-[0_6px_16px_-6px_rgb(0_0_0/0.45)] ring-4 ring-paper"
                        >
                            <Plus size={24} aria-hidden />
                            <span className="sr-only">{t("newEntry")}</span>
                        </button>
                    </li>
                    <li>
                        <Link
                            href="/budgets"
                            aria-current={isCurrent("/budgets") ? "page" : undefined}
                            className={`flex flex-col items-center gap-0.5 py-2 text-[0.7rem] ${isCurrent("/budgets") ? "font-semibold text-ink" : "text-ink-3"}`}
                        >
                            <Wallet size={20} aria-hidden className={isCurrent("/budgets") ? "text-accent" : ""} />
                            {t("budgets")}
                        </Link>
                    </li>
                    <li>
                        <button
                            onClick={() => setSheetOpen(true)}
                            aria-expanded={sheetOpen}
                            aria-controls="mobil-menu"
                            className="flex w-full flex-col items-center gap-0.5 py-2 text-[0.7rem] text-ink-3"
                        >
                            <Menu size={20} aria-hidden />
                            {t("menu")}
                        </button>
                    </li>
                </ul>
            </nav>

            {/* Mobil: tüm bölümler */}
            {sheetOpen && (
                <div className="fixed inset-0 z-50 lg:hidden">
                    <button aria-label={t("closeMenu")} className="absolute inset-0 bg-ink/40" onClick={() => setSheetOpen(false)} />
                    <div
                        id="mobil-menu"
                        role="dialog"
                        aria-modal="true"
                        aria-label={t("menu")}
                        className="settle absolute inset-x-0 bottom-0 rounded-t-[10px] bg-cloth px-4 pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-cloth-ink"
                    >
                        <div className="mb-3 flex items-center justify-between">
                            <span className="font-serif text-lg font-semibold">{t("sections")}</span>
                            <button onClick={() => setSheetOpen(false)} className="rounded-[3px] p-2 text-cloth-muted hover:text-cloth-ink" autoFocus>
                                <X size={20} aria-hidden />
                                <span className="sr-only">{t("close")}</span>
                            </button>
                        </div>
                        <ul className="grid grid-cols-2 gap-1">
                            {[...primary.filter((l) => !BOTTOM_BAR.includes(l.href)), ...secondary, { href: "/profile", labelKey: "profile" as const, Icon: UserRound }].map(({ href, labelKey, Icon }) => (
                                <li key={href}>
                                    <Link
                                        href={href}
                                        aria-current={isCurrent(href) ? "page" : undefined}
                                        className={`flex items-center gap-3 rounded-[4px] px-3 py-3 ${isCurrent(href) ? "bg-paper font-semibold text-ink" : "hover:bg-cloth-2"}`}
                                    >
                                        <Icon size={18} aria-hidden className={isCurrent(href) ? "text-accent" : "text-cloth-muted"} />
                                        {t(labelKey)}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        <div className="mt-4 flex items-center justify-between border-t border-cloth-ink/15 pt-4">
                            <ThemeSwitch />
                            <button onClick={handleLogout} className="inline-flex items-center gap-2 rounded-[3px] px-3 py-2 text-sm text-cloth-muted hover:text-cloth-ink">
                                <LogOut size={16} aria-hidden /> {t("logout")}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
};

export default Navbar;
