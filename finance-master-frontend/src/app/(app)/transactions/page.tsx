"use client";

import React, { useEffect, useRef, useState } from "react";
import { useSearchParams } from "next/navigation";
import Link from "next/link";
import { ChevronLeft, ChevronRight, FileUp, Pencil, Search, Trash2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Account, Transaction } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import ExportMenu from "@/components/ExportMenu";
import { SEARCH_INPUT_ID } from "@/components/QuickEntry";
import TransactionForm from "@/components/TransactionForm";
import { Amount, Button, PageHeader, fieldClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { formatDate } from "@/utils/format";
import { scrollBehavior } from "@/utils/motion";

type Meta = { current_page: number; last_page: number; total: number };

const emptyFilters = { q: "", type: "", from: "", to: "" };

const Transactions = () => {
    const t = useTranslations("transactions");
    const { user } = useAuth();
    const searchParams = useSearchParams();
    const invalidate = useInvalidate();
    const locale = user?.locale ?? "tr";

    const [filters, setFilters] = useState(emptyFilters);
    const q = useDebouncedValue(filters.q.trim(), 300);
    const [editing, setEditing] = useState<Transaction | null>(null);
    const amountRef = useRef<HTMLInputElement | null>(null);
    const formRef = useRef<HTMLDivElement | null>(null);
    const searchRef = useRef<HTMLInputElement | null>(null);

    const wantsNew = searchParams.has("yeni");
    const wantsSearch = searchParams.has("ara");
    const accountFilter = searchParams.get("hesap") ? Number(searchParams.get("hesap")) : null;

    // Sayfa numarası filtrelere bağlı tutulur; herhangi bir filtre değişince 1. sayfaya dönülür.
    const query = { account: accountFilter, q, type: filters.type, from: filters.from, to: filters.to };
    const querySignature = JSON.stringify(query);
    const [pager, setPager] = useState({ signature: querySignature, page: 1 });
    const page = pager.signature === querySignature ? pager.page : 1;
    const setPage = (p: number) => setPager({ signature: querySignature, page: p });
    const filtering = Boolean(q || filters.type || filters.from || filters.to);

    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const list = useApi(["ledger", "transactions", { ...query, page }], async () => {
        const res = await api.get<{ data: Transaction[]; meta: Meta }>("/transactions", {
            params: {
                page,
                account_id: accountFilter ?? undefined,
                q: q || undefined,
                type: filters.type || undefined,
                from: filters.from || undefined,
                to: filters.to || undefined,
            },
        });
        return res.data;
    }, { keepPrevious: true });

    const accountList = accounts.data ?? [];
    const filteredAccount = accountList.find((a) => a.id === accountFilter);

    // Kısayoldan gelindiyse ilgili alana odaklan: "yeni" → tutar, "ara" → arama.
    useEffect(() => {
        if (wantsNew) {
            formRef.current?.scrollIntoView({ behavior: scrollBehavior(), block: "start" });
            amountRef.current?.focus({ preventScroll: true });
        }
    }, [wantsNew]);
    useEffect(() => {
        if (wantsSearch) searchRef.current?.focus();
    }, [wantsSearch]);

    const changeFilter = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setFilters((f) => ({ ...f, [e.target.name]: e.target.value }));

    const handleDelete = async (id: number) => {
        if (!window.confirm(t("toast.confirmDelete"))) return;
        try {
            await api.delete(`/transactions/${id}`);
            toast.success(t("toast.deleted"));
            if (editing?.id === id) setEditing(null);
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    const startEdit = (tx: Transaction) => {
        setEditing(tx);
        formRef.current?.scrollIntoView({ behavior: scrollBehavior(), block: "start" });
        // Form yeniden kurulduktan sonra odaklan.
        requestAnimationFrame(() => amountRef.current?.focus({ preventScroll: true }));
    };

    const meta = list.data?.meta;

    return (
        <div className="settle">
            <PageHeader
                title={t("title")}
                note={
                    filteredAccount ? (
                        <>
                            {t.rich("note.filtered", {
                                name: filteredAccount.name,
                                b: (c) => <strong className="font-semibold text-ink">{c}</strong>,
                            })}{" "}
                            <Link href="/transactions" className="inline-flex items-center gap-0.5 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                <X size={13} aria-hidden /> {t("note.clearFilter")}
                            </Link>
                        </>
                    ) : meta ? (filtering ? t("note.found", { total: meta.total }) : t("note.total", { total: meta.total })) : t("note.default")
                }
                action={
                    <div className="relative flex flex-wrap items-center gap-2">
                        <Link href="/import" className="inline-flex items-center gap-1.5 rounded-[3px] border border-rule-strong px-3 py-2 text-sm text-ink transition-colors hover:border-ink-3 hover:bg-paper-2">
                            <FileUp size={16} aria-hidden /> {t("importAction")}
                        </Link>
                        <ExportMenu
                            locale={locale}
                            total={meta?.total}
                            filters={{
                                account_id: accountFilter ?? undefined,
                                q: q || undefined,
                                type: filters.type || undefined,
                                from: filters.from || undefined,
                                to: filters.to || undefined,
                            }}
                        />
                    </div>
                }
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label={t("ledger.label")} className="order-2 lg:order-1">
                    <search className="mb-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto_auto_auto] sm:items-end">
                        <label className="relative block">
                            <span className="sr-only">{t("filters.search")}</span>
                            <Search size={16} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-3" aria-hidden />
                            <input
                                ref={searchRef}
                                id={SEARCH_INPUT_ID}
                                name="q"
                                type="search"
                                value={filters.q}
                                onChange={changeFilter}
                                placeholder={t("filters.searchPlaceholder")}
                                aria-keyshortcuts="/"
                                className={`${fieldClass} mt-0 pl-9`}
                            />
                        </label>
                        <label className="block">
                            <span className="sr-only">{t("filters.type")}</span>
                            <select name="type" value={filters.type} onChange={changeFilter} className={`${fieldClass} mt-0`}>
                                <option value="">{t("filters.allTypes")}</option>
                                <option value="expense">{t("form.expense")}</option>
                                <option value="income">{t("form.income")}</option>
                            </select>
                        </label>
                        <label className="block text-xs text-ink-3">{t("filters.from")}
                            <input name="from" type="date" value={filters.from} onChange={changeFilter} max={filters.to || undefined} className={`${fieldClass} mt-0.5 py-1.5`} />
                        </label>
                        <label className="block text-xs text-ink-3">{t("filters.to")}
                            <input name="to" type="date" value={filters.to} onChange={changeFilter} min={filters.from || undefined} className={`${fieldClass} mt-0.5 py-1.5`} />
                        </label>
                        {filtering && (
                            <p className="flex items-center gap-2 text-xs text-ink-3 sm:col-span-4" aria-live="polite">
                                {list.fetching ? t("filters.searching") : meta ? t("filters.results", { total: meta.total }) : null}
                                <button type="button" onClick={() => setFilters(emptyFilters)} className="inline-flex items-center gap-0.5 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                    <X size={12} aria-hidden /> {t("filters.clear")}
                                </button>
                            </p>
                        )}
                    </search>
                    {list.loading && <LoadingState rows={8} />}
                    {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                    {list.data && !list.loading && (
                        list.data.data.length === 0 ? (
                            filtering ? (
                                <EmptyState title={t("filters.noResultsTitle")} hint={t("filters.noResultsHint")} />
                            ) : (
                                <EmptyState title={t("ledger.emptyTitle")} hint={t("ledger.emptyHint")} />
                            )
                        ) : (
                            <>
                                <div className="overflow-hidden rounded-[4px] border border-rule bg-sheet">
                                    <table className="w-full text-sm">
                                        <caption className="sr-only">{t("ledger.caption", { page: meta?.current_page ?? 1 })}</caption>
                                        <thead>
                                            <tr className="border-b border-ink text-left text-xs font-semibold text-ink-2">
                                                <th scope="col" className="hidden w-24 py-2.5 pl-6 font-semibold sm:table-cell">{t("ledger.date")}</th>
                                                <th scope="col" className="py-2.5 pr-3 pl-5 font-semibold sm:pl-0">{t("ledger.description")}</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">{t("ledger.income")}</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">{t("ledger.expense")}</th>
                                                <th scope="col" className="py-2.5 pr-3 text-right font-semibold sm:hidden">{t("ledger.amount")}</th>
                                                <th scope="col" className="w-[4.5rem] py-2.5 pr-2"><span className="sr-only">{t("ledger.actions")}</span></th>
                                            </tr>
                                        </thead>
                                        <tbody className="margin-rule">
                                            {list.data.data.map((tx) => (
                                                <tr
                                                    key={tx.id}
                                                    className={`group border-b border-rule last:border-0 transition-colors hover:bg-paper ${editing?.id === tx.id ? "bg-accent-wash" : ""}`}
                                                >
                                                    <td className="figures hidden py-2.5 pl-6 align-top whitespace-nowrap text-ink-2 sm:table-cell">
                                                        {formatDate(tx.date, locale).replace(/,? \d{4}$/, "")}
                                                    </td>
                                                    <td className="max-w-0 py-2.5 pr-3 pl-5 align-top sm:pl-0">
                                                        <span className="block truncate text-ink">{tx.description || tx.category || "-"}</span>
                                                        <span className="block truncate text-xs text-ink-3">
                                                            <span className="figures sm:hidden">{formatDate(tx.date, locale).replace(/,? \d{4}$/, "")}{tx.description ? " · " : ""}</span>
                                                            {[tx.description && tx.category, !filteredAccount && accountList.length > 1 && tx.account, tx.is_reversal && t("ledger.reversal")].filter(Boolean).join(" · ")}
                                                        </span>
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {tx.type === "income" && <Amount value={tx.amount} kind="income" currency={tx.currency} locale={locale} />}
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {tx.type === "expense" && <Amount value={tx.amount} kind="expense" currency={tx.currency} locale={locale} />}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right align-top sm:hidden">
                                                        <Amount value={tx.amount} kind={tx.type} currency={tx.currency} locale={locale} />
                                                    </td>
                                                    <td className="py-1.5 pr-2 text-right align-top whitespace-nowrap">
                                                        {!tx.is_reversal && <button
                                                            onClick={() => startEdit(tx)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-paper-2 hover:text-ink"
                                                            title={t("ledger.edit")}
                                                        >
                                                            <Pencil size={15} aria-hidden /><span className="sr-only">{t("ledger.editItem", { item: tx.description || tx.category || "" })}</span>
                                                        </button>}
                                                        <button
                                                            onClick={() => handleDelete(tx.id)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-danger-wash hover:text-danger"
                                                            title={t("ledger.delete")}
                                                        >
                                                            <Trash2 size={15} aria-hidden /><span className="sr-only">{t("ledger.deleteItem", { item: tx.description || tx.category || "" })}</span>
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {meta && meta.last_page > 1 && (
                                    <nav aria-label={t("pagination.label")} className="mt-4 flex items-center justify-between gap-3 text-sm">
                                        <Button variant="quiet" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                                            <ChevronLeft size={16} aria-hidden /> {t("pagination.previous")}
                                        </Button>
                                        <span className="figures text-ink-2">{t("pagination.pageOf", { current: meta.current_page, last: meta.last_page })}</span>
                                        <Button variant="quiet" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>
                                            {t("pagination.next")} <ChevronRight size={16} aria-hidden />
                                        </Button>
                                    </nav>
                                )}
                            </>
                        )
                    )}
                </section>

                {/* Kayıt fişi */}
                <div
                    ref={formRef}
                    className="order-1 h-fit scroll-mt-20 rounded-[4px] border border-rule-strong bg-sheet shadow-[0_10px_30px_-18px_rgb(0_0_0/0.35)] lg:sticky lg:top-10 lg:order-2"
                >
                    <div className="flex items-baseline justify-between border-b border-dashed border-rule-strong px-4 py-3">
                        <h2 className="font-serif text-lg font-semibold">{editing ? t("form.editTitle") : t("form.title")}</h2>
                        {editing ? (
                            <span className="figures text-xs text-ink-3">{t("form.number", { id: editing.id })}</span>
                        ) : (
                            <kbd className="rounded-[2px] border border-rule-strong px-1.5 text-[0.7rem] text-ink-3" title={t("form.shortcutHint")}>N</kbd>
                        )}
                    </div>
                    <div className="p-4">
                        <TransactionForm
                            key={editing?.id ?? "yeni"}
                            editing={editing}
                            preferredAccountId={accountFilter}
                            amountRef={amountRef}
                            onDone={() => setEditing(null)}
                            onCancel={editing ? () => setEditing(null) : undefined}
                        />
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Transactions;
