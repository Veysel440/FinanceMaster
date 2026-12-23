"use client";

import React from "react";
import Link from "next/link";
import { ArrowRight, Check, CheckCheck } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage } from "@/api/axios";
import type { AppNotification } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { isMoneyHidden } from "@/utils/privacy";
import { privateText } from "@/utils/privateText";

type Meta = { current_page: number; last_page: number; total: number; unread: number };
type Page = { data: AppNotification[]; meta: Meta };

export default function Notifications() {
    const t = useTranslations("notifications");
    const { user } = useAuth();
    const locale = user?.locale === "en" ? "en-US" : "tr-TR";

    const { data, setData, loading, error, reload } = useApi(["notifications"], async () => {
        const res = await api.get<Page>("/notifications");
        return res.data;
    });

    const markRead = async (id: string) => {
        try {
            await api.post(`/notifications/${id}/read`);
            setData((prev) => prev && {
                data: prev.data.map((n) => (n.id === id ? { ...n, read: true } : n)),
                meta: { ...prev.meta, unread: Math.max(prev.meta.unread - 1, 0) },
            });
        } catch (err) {
            toast.error(errorMessage(err, t("toast.updateFailed")));
        }
    };

    const markAllRead = async () => {
        try {
            await api.post("/notifications/read-all");
            setData((prev) => prev && {
                data: prev.data.map((n) => ({ ...n, read: true })),
                meta: { ...prev.meta, unread: 0 },
            });
            toast.success(t("toast.allRead"));
        } catch (err) {
            toast.error(errorMessage(err, t("toast.actionFailed")));
        }
    };

    const unread = data?.meta.unread ?? 0;
    // Tutar cümlenin içinde gelir; gizlilik modunda metinden çıkarılır.
    const visible = (text: string) => privateText(text, isMoneyHidden());
    const stamp = (d: string) =>
        new Intl.DateTimeFormat(locale, { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }).format(new Date(d));

    return (
        <div className="settle max-w-3xl">
            <PageHeader
                title={t("title")}
                note={unread > 0 ? t("unreadNote", { count: unread }) : t("note")}
                action={unread > 0 && (
                    <Button variant="quiet" onClick={markAllRead}><CheckCheck size={16} aria-hidden /> {t("markAllRead")}</Button>
                )}
            />

            {loading && <LoadingState rows={4} />}
            {error && <ErrorState message={error} onRetry={reload} />}
            {data && !loading && (
                data.data.length === 0 ? (
                    <EmptyState title={t("empty.title")} hint={t("empty.hint")} />
                ) : (
                    <ol className="relative">
                        {data.data.map((n) => (
                            <li key={n.id} className="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-4 border-b border-rule py-4 sm:grid-cols-[8rem_minmax(0,1fr)]">
                                {n.created_at ? (
                                    <time dateTime={n.created_at} className="figures pt-0.5 text-xs text-ink-3">{stamp(n.created_at)}</time>
                                ) : (
                                    <span aria-hidden />
                                )}
                                <div className="min-w-0">
                                    <div className="flex items-start gap-2">
                                        {!n.read && <span className="mt-2 h-2 w-2 shrink-0 rounded-full bg-accent" aria-hidden />}
                                        <h2 className={`text-[0.98rem] ${n.read ? "text-ink-2" : "font-semibold text-ink"}`}>
                                            {!n.read && <span className="sr-only">{t("unreadPrefix")}</span>}
                                            {visible(n.title)}
                                        </h2>
                                    </div>
                                    <p className={`mt-1 text-sm ${n.read ? "text-ink-3" : "text-ink-2"}`}>{visible(n.body)}</p>
                                    {(n.url || !n.read) && (
                                        <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                                            {n.url && (
                                                <Link
                                                    href={n.url}
                                                    onClick={() => { if (!n.read) void markRead(n.id); }}
                                                    aria-label={t("openItem", { title: visible(n.title) })}
                                                    className="inline-flex items-center gap-1 text-xs font-semibold text-accent underline decoration-accent/40 underline-offset-2 hover:decoration-accent"
                                                >
                                                    {t("open")} <ArrowRight size={13} aria-hidden />
                                                </Link>
                                            )}
                                            {!n.read && (
                                                <button onClick={() => markRead(n.id)} className="inline-flex items-center gap-1 text-xs font-medium text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                                    <Check size={13} aria-hidden /> {t("markRead")}
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ol>
                )
            )}
        </div>
    );
}
