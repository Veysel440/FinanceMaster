"use client";

import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from "react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { X } from "lucide-react";
import { useTranslations } from "next-intl";
import TransactionForm from "./TransactionForm";

type QuickEntryContextType = { open: () => void };

const QuickEntryContext = createContext<QuickEntryContextType>({ open: () => {} });

/** "Yeni kayıt" düğmeleri bu kancayla paneli açar. */
export function useQuickEntry() {
    return useContext(QuickEntryContext);
}

/** Yazı yazılan bir alandayken kısayollar devreye girmez. */
function isTyping(target: EventTarget | null) {
    const el = target as HTMLElement | null;
    if (!el) return false;
    return el.isContentEditable || ["INPUT", "TEXTAREA", "SELECT"].includes(el.tagName);
}

export const SEARCH_INPUT_ID = "islem-ara";

/**
 * Hızlı kayıt paneli ve klavye kısayolları:
 * - N: her sayfadan yeni kayıt paneli
 * - /: işlem araması (İşlemler sayfasına gider ve arama kutusuna odaklanır)
 * Panel yerel <dialog> öğesidir: odak içinde kalır, Esc kapatır, kapanınca
 * odak açan düğmeye döner.
 */
export function QuickEntryProvider({ children }: { children: React.ReactNode }) {
    const t = useTranslations("transactions.panel");
    const router = useRouter();
    const pathname = usePathname();
    const searchParams = useSearchParams();
    const dialogRef = useRef<HTMLDialogElement | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    // Her açılışta temiz fiş.
    const [session, setSession] = useState(0);

    // Hesap filtresi açıkken panel o hesabı önerir.
    const preferredAccountId = pathname === "/transactions" && searchParams.get("hesap") ? Number(searchParams.get("hesap")) : null;

    const open = useCallback(() => {
        setSession((s) => s + 1);
        setIsOpen(true);
        dialogRef.current?.showModal();
    }, []);

    const close = useCallback(() => dialogRef.current?.close(), []);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey || isTyping(e.target)) return;
            if (dialogRef.current?.open) return;
            if (e.key === "n" || e.key === "N") {
                e.preventDefault();
                open();
            } else if (e.key === "/") {
                e.preventDefault();
                const input = document.getElementById(SEARCH_INPUT_ID);
                if (input) input.focus();
                else router.push("/transactions?ara=1");
            }
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [open, router]);

    return (
        <QuickEntryContext.Provider value={{ open }}>
            {children}
            <dialog
                ref={dialogRef}
                aria-labelledby="hizli-kayit-baslik"
                onClose={() => setIsOpen(false)}
                // Arka plana tıklayınca kapanır (dialog öğesinin kendisine gelen tıklama).
                onClick={(e) => e.target === e.currentTarget && close()}
                className="quick-entry m-0 mt-auto max-h-[92dvh] w-full max-w-none overflow-y-auto rounded-t-[10px] border border-rule-strong bg-sheet p-0 text-ink shadow-[0_-12px_40px_-12px_rgb(0_0_0/0.45)] backdrop:bg-[rgb(18_20_28/0.45)] sm:mr-0 sm:ml-auto sm:h-dvh sm:max-h-none sm:w-[24rem] sm:rounded-none sm:rounded-l-[6px]"
            >
                <div className="flex items-baseline justify-between border-b border-dashed border-rule-strong px-5 py-4">
                    <div>
                        <h2 id="hizli-kayit-baslik" className="font-serif text-xl font-semibold">{t("title")}</h2>
                        <p className="mt-0.5 text-xs text-ink-3">{t("hint")}</p>
                    </div>
                    <button type="button" onClick={close} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                        <X size={18} aria-hidden />
                        <span className="sr-only">{t("close")}</span>
                    </button>
                </div>
                <div className="p-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))]">
                    {isOpen && (
                        <TransactionForm
                            key={session}
                            idPrefix="panel"
                            autoFocus
                            preferredAccountId={preferredAccountId}
                            onDone={() => close()}
                        />
                    )}
                </div>
            </dialog>
        </QuickEntryContext.Provider>
    );
}
