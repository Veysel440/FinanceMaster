import React from "react";
import toast from "react-hot-toast";
import api, { errorMessage } from "../api/axios";
import type { AppNotification } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";

type Meta = { current_page: number; last_page: number; total: number; unread: number };
type Page = { data: AppNotification[]; meta: Meta };

export default function Notifications() {
    const { user } = useAuth();
    const locale = user?.locale === "en" ? "en-US" : "tr-TR";

    const { data, setData, loading, error, reload } = useApi(async () => {
        const res = await api.get<Page>("/notifications");
        return res.data;
    });

    const markRead = async (id: string) => {
        try {
            await api.post(`/notifications/${id}/read`);
            setData((prev: Page | null) => prev && {
                data: prev.data.map((n) => (n.id === id ? { ...n, read: true } : n)),
                meta: { ...prev.meta, unread: Math.max(prev.meta.unread - 1, 0) },
            });
        } catch (err) {
            toast.error(errorMessage(err, "Bildirim güncellenemedi."));
        }
    };

    const markAllRead = async () => {
        try {
            await api.post("/notifications/read-all");
            setData((prev: Page | null) => prev && {
                data: prev.data.map((n) => ({ ...n, read: true })),
                meta: { ...prev.meta, unread: 0 },
            });
            toast.success("Tüm bildirimler okundu olarak işaretlendi.");
        } catch (err) {
            toast.error(errorMessage(err, "İşlem başarısız."));
        }
    };

    const unread = data?.meta.unread ?? 0;

    return (
        <div className="mx-auto max-w-2xl space-y-4 p-4">
            <div className="flex items-center justify-between gap-2">
                <h1 className="text-2xl font-bold">
                    Bildirimler
                    {unread > 0 && <span className="ml-2 rounded-full bg-blue-600 px-2 py-0.5 text-sm text-white">{unread}</span>}
                </h1>
                {unread > 0 && (
                    <button onClick={markAllRead} className="rounded bg-blue-600 px-3 py-1 text-sm text-white">Tümünü okundu işaretle</button>
                )}
            </div>

            {loading && <LoadingState />}
            {error && <ErrorState message={error} onRetry={reload} />}
            {data && !loading && (
                data.data.length === 0 ? (
                    <EmptyState title="Bildirim yok" hint="Bütçe aşımları ve aylık özetler burada görünür." />
                ) : (
                    <ul className="space-y-3">
                        {data.data.map((n) => (
                            <li
                                key={n.id}
                                className={`rounded-lg border p-3 ${n.read ? "bg-white dark:border-gray-700 dark:bg-gray-800" : "border-blue-200 bg-blue-50 dark:border-blue-900 dark:bg-blue-950/40"}`}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <div className="font-semibold">
                                        {!n.read && <span className="sr-only">Okunmamış: </span>}
                                        {n.title}
                                    </div>
                                    <time dateTime={n.created_at} className="text-xs opacity-70">
                                        {new Date(n.created_at).toLocaleString(locale)}
                                    </time>
                                </div>
                                <p className="mt-1 text-sm">{n.body}</p>
                                {!n.read && (
                                    <button onClick={() => markRead(n.id)} className="mt-2 text-xs text-blue-600 hover:underline dark:text-blue-400">
                                        Okundu işaretle
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )
            )}
        </div>
    );
}
