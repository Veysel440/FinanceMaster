"use client";

import React, { useEffect, useId, useRef, useState } from "react";
import { Download, FileSpreadsheet, FileText } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api from "@/api/axios";
import { blobErrorMessage, saveBlob } from "@/utils/download";
import { isoDate } from "@/utils/format";

type Format = "csv" | "xlsx";

export type ExportFilters = {
    account_id?: number;
    q?: string;
    type?: string;
    from?: string;
    to?: string;
};

const FORMATS: { format: Format; Icon: typeof FileText }[] = [
    { format: "xlsx", Icon: FileSpreadsheet },
    { format: "csv", Icon: FileText },
];

/**
 * İşlem listesini, ekrandaki filtrelerle, Excel ya da CSV olarak indirir
 * (ADR 0029). Menü düğmesi: Enter/Boşluk açar, oklar seçenekler arasında
 * gezer, Escape ve dışarı tıklama kapatır, odak düğmeye döner.
 */
export default function ExportMenu({ filters, total, locale }: { filters: ExportFilters; total: number | undefined; locale: string }) {
    const t = useTranslations("transactions.export");
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState<Format | null>(null);
    const rootRef = useRef<HTMLDivElement>(null);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const itemRefs = useRef<(HTMLButtonElement | null)[]>([]);
    const menuId = useId();
    const empty = total === 0;

    useEffect(() => {
        if (!open) return;
        const onPointer = (e: PointerEvent) => {
            if (!rootRef.current?.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener("pointerdown", onPointer);
        requestAnimationFrame(() => itemRefs.current.find((el) => el && !el.disabled)?.focus());
        return () => document.removeEventListener("pointerdown", onPointer);
    }, [open]);

    const close = () => {
        setOpen(false);
        buttonRef.current?.focus();
    };

    const onMenuKey = (e: React.KeyboardEvent) => {
        const items = itemRefs.current.filter((el): el is HTMLButtonElement => !!el && !el.disabled);
        const at = items.indexOf(document.activeElement as HTMLButtonElement);
        if (e.key === "Escape") {
            e.preventDefault();
            close();
        } else if (e.key === "ArrowDown" || e.key === "ArrowUp") {
            e.preventDefault();
            const next = (at + (e.key === "ArrowDown" ? 1 : -1) + items.length) % items.length;
            items[next]?.focus();
        } else if (e.key === "Tab") {
            setOpen(false);
        }
    };

    const download = async (format: Format) => {
        setBusy(format);
        try {
            const res = await api.get<Blob>("/transactions/export", {
                params: { ...filters, format },
                responseType: "blob",
            });
            const name = locale === "en" ? "transactions" : "islemler";
            saveBlob(res.data, `financemaster-${name}-${isoDate(new Date())}.${format}`);
            toast.success(t("done"));
            close();
        } catch (err) {
            toast.error(await blobErrorMessage(err, t("failed")));
        } finally {
            setBusy(null);
        }
    };

    return (
        // Dar ekranda menü, sayfanın verdiği konumlanmış kapsayıcıya (eylem grubu) göre
        // sola yaslanır; geniş ekranda bu düğmenin sağ kenarına.
        <div ref={rootRef} className="sm:relative">
            <button
                ref={buttonRef}
                type="button"
                aria-haspopup="menu"
                aria-expanded={open}
                aria-controls={open ? menuId : undefined}
                onClick={() => setOpen((v) => !v)}
                onKeyDown={(e) => {
                    if (e.key === "ArrowDown" && !open) {
                        e.preventDefault();
                        setOpen(true);
                    } else if (e.key === "Escape" && open) {
                        e.preventDefault();
                        setOpen(false);
                    }
                }}
                className="inline-flex items-center gap-1.5 rounded-[3px] border border-rule-strong px-3 py-2 text-sm text-ink transition-colors hover:border-ink-3 hover:bg-paper-2 aria-expanded:border-ink-3 aria-expanded:bg-paper-2"
            >
                <Download size={16} aria-hidden /> {t("button")}
            </button>
            {open && (
                <div
                    id={menuId}
                    role="menu"
                    aria-label={t("menuLabel")}
                    onKeyDown={onMenuKey}
                    className="absolute top-full left-0 z-30 sm:right-0 sm:left-auto mt-1.5 w-72 max-w-[calc(100vw-2rem)] rounded-[4px] border border-rule-strong bg-sheet p-1.5 shadow-[0_8px_24px_-12px_rgb(0_0_0/0.35)]"
                >
                    {FORMATS.map(({ format, Icon }, i) => (
                        <button
                            key={format}
                            ref={(el) => {
                                itemRefs.current[i] = el;
                            }}
                            type="button"
                            role="menuitem"
                            disabled={busy !== null || empty}
                            aria-busy={busy === format}
                            onClick={() => download(format)}
                            className="flex w-full items-start gap-2.5 rounded-[3px] px-2.5 py-2 text-left transition-colors hover:bg-paper-2 focus-visible:bg-paper-2 disabled:cursor-not-allowed disabled:opacity-55"
                        >
                            <Icon size={18} aria-hidden className="mt-0.5 shrink-0 text-ink-3" />
                            <span className="min-w-0">
                                <span className="block text-sm font-medium text-ink">
                                    {busy === format ? t("preparing") : t(`${format}.label`)}
                                </span>
                                <span className="block text-xs text-ink-3">{t(`${format}.hint`)}</span>
                            </span>
                        </button>
                    ))}
                    <p className="mt-1 border-t border-rule px-2.5 pt-2 pb-1 text-xs text-ink-3">
                        {empty ? t("empty") : total === undefined ? t("scopeUnknown") : t("scope", { total })}
                    </p>
                </div>
            )}
        </div>
    );
}
