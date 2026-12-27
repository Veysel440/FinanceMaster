"use client";

import React, { useRef, useState } from "react";
import Link from "next/link";
import { ArrowRight, Archive, ArchiveRestore, Pencil, Repeat, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, AccountType, Transfer } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, isoDate } from "@/utils/format";
import { fromMinor, minorOf } from "@/utils/money";
import { AMOUNT_PATTERN, normalizeAmountInput } from "@/utils/amountInput";

// Hesap türünün mesaj anahtarı (accounts.types.*); etiket render sırasında çözülür.
const TYPE_KEYS = {
    bank: "bank",
    cash: "cash",
    credit_card: "creditCard",
    savings: "savings",
} as const satisfies Record<AccountType, string>;

const CURRENCIES = ["TRY", "USD", "EUR"] as const;

const emptyAccount = (currency: string) => ({
    name: "", type: "bank" as AccountType, currency, opening_balance: "",
    // Yalnızca kredi kartında gönderilir.
    statement_day: "", payment_due_days: "10", due_shift: "none", credit_limit: "",
    // Her hesap türünde (banka kartı da olabilir): SMS'teki "****1234" bununla eşleşir.
    card_last_four: "",
});
const emptyTransfer = () => ({ from_account_id: "", to_account_id: "", amount: "", to_amount: "", date: isoDate(new Date()), description: "" });

type Totals = Record<string, number>;

const Accounts = () => {
    const t = useTranslations("accounts");
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [accountForm, setAccountForm] = useState(() => emptyAccount(currency));
    const [editId, setEditId] = useState<number | null>(null);
    const [transferForm, setTransferForm] = useState(emptyTransfer);
    const [saving, setSaving] = useState<"account" | "transfer" | null>(null);
    // Ağ hatasında yeniden denenen gönderim sunucuda ikinci kayıt açmasın.
    const accountKey = useRef(newIdempotencyKey());
    const transferKey = useRef(newIdempotencyKey());

    // Arşivdekiler de gelir (en sonda): ayrı bölümde gösterilip geri açılabilir.
    const accounts = useApi(["ledger", "accounts", "with-archived"], async () =>
        unwrap<Account[]>(await api.get("/accounts", { params: { archived: 1 } })));
    const transfers = useApi(["ledger", "transfers"], async () => unwrap<Transfer[]>(await api.get("/transfers")));

    const list = (accounts.data ?? []).filter((a) => !a.archived);
    const archivedList = (accounts.data ?? []).filter((a) => a.archived);
    const from = list.find((a) => String(a.id) === transferForm.from_account_id);
    const targets = list.filter((a) => a.id !== from?.id);

    // Gönderen hesap alıcı listesinde yoktur; artık listede olmayan seçim geçersiz sayılır.
    const to = targets.find((a) => String(a.id) === transferForm.to_account_id);
    const toAccountId = to ? transferForm.to_account_id : "";
    // Para birimleri farklıysa hesaba giren tutar da sorulur (ADR 0076).
    const exchange = from !== undefined && to !== undefined && from.currency !== to.currency;

    const totals = list.reduce<Totals>((acc, a) => {
        acc[a.currency] = (acc[a.currency] ?? 0) + minorOf(a.balance);
        return acc;
    }, {});

    const money = (v: number | string, cur: string) => formatMoney(Math.abs(Number(v)), cur, locale);
    const signed = (v: number | string, cur: string) => `${Number(v) < 0 ? "−" : ""}${money(v, cur)}`;

    const invalidate = useInvalidate();

    const resetAccount = () => { setAccountForm(emptyAccount(currency)); setEditId(null); };

    const submitAccount = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving("account");
        const isCard = accountForm.type === "credit_card";
        const payload = {
            name: accountForm.name.trim(),
            type: accountForm.type,
            opening_balance: normalizeAmountInput(accountForm.opening_balance) || "0",
            ...(editId ? {} : { currency: accountForm.currency }),
            card_last_four: accountForm.card_last_four.trim() || null,
            ...(isCard ? {
                statement_day: accountForm.statement_day ? Number(accountForm.statement_day) : null,
                payment_due_days: accountForm.payment_due_days ? Number(accountForm.payment_due_days) : null,
                due_shift: accountForm.due_shift,
                credit_limit: normalizeAmountInput(accountForm.credit_limit) || null,
            } : {}),
        };
        try {
            if (editId) {
                await api.put(`/accounts/${editId}`, payload);
                toast.success(t("toast.accountUpdated"));
            } else {
                await api.post("/accounts", payload, idempotent(accountKey.current));
                accountKey.current = newIdempotencyKey();
                toast.success(t("toast.accountCreated"));
            }
            resetAccount();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? t("toast.accountUpdateFailed") : t("toast.accountCreateFailed")));
        } finally {
            setSaving(null);
        }
    };

    const startEdit = (a: Account) => {
        setAccountForm({
            name: a.name, type: a.type, currency: a.currency, opening_balance: a.opening_balance,
            statement_day: a.statement_day ? String(a.statement_day) : "",
            payment_due_days: a.payment_due_days ? String(a.payment_due_days) : "10",
            due_shift: a.due_shift,
            credit_limit: a.credit_limit ?? "",
            card_last_four: a.card_last_four ?? "",
        });
        setEditId(a.id);
    };

    const removeAccount = async (a: Account) => {
        if (!window.confirm(t("toast.confirmRemoveAccount", { name: a.name }))) return;
        try {
            const res = await api.delete<{ message: string; result: "archived" | "deleted" }>(`/accounts/${a.id}`);
            toast.success(res.data.message);
            if (editId === a.id) resetAccount();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.accountRemoveFailed")));
        }
    };

    const restoreAccount = async (a: Account) => {
        try {
            await api.post(`/accounts/${a.id}/restore`);
            toast.success(t("toast.accountRestored", { name: a.name }));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.accountRestoreFailed")));
        }
    };

    const submitTransfer = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving("transfer");
        const payload = {
            from_account_id: Number(transferForm.from_account_id),
            to_account_id: Number(toAccountId),
            // Metin olarak gider: kayan nokta yuvarlaması kuruşu bozmaz.
            amount: normalizeAmountInput(transferForm.amount),
            to_amount: exchange ? normalizeAmountInput(transferForm.to_amount) : null,
            date: transferForm.date,
            description: transferForm.description.trim() || null,
        };
        try {
            await api.post("/transfers", payload, idempotent(transferKey.current));
            transferKey.current = newIdempotencyKey();
            toast.success(t("toast.transferDone"));
            setTransferForm(emptyTransfer());
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.transferFailed")));
        } finally {
            setSaving(null);
        }
    };

    const removeTransfer = async (tr: Transfer) => {
        if (!window.confirm(t("toast.confirmDeleteTransfer"))) return;
        try {
            await api.delete(`/transfers/${tr.id}`);
            toast.success(t("toast.transferDeleted"));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.transferDeleteFailed")));
        }
    };

    const changeAccount = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setAccountForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const changeTransfer = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setTransferForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    return (
        <div className="settle">
            <PageHeader
                title={t("title")}
                note={t("note")}
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="min-w-0 space-y-8">
                    <Sheet
                        title={t("balances.title")}
                        id="bakiyeler"
                        aside={
                            Object.keys(totals).length > 0 && (
                                <span className="figures text-sm text-ink-2">
                                    {Object.entries(totals).map(([cur, v], i) => (
                                        <span key={cur}>{i > 0 && " · "}<span className={v < 0 ? "text-danger" : "text-ink"}>{signed(fromMinor(v), cur)}</span></span>
                                    ))}
                                </span>
                            )
                        }
                    >
                        {accounts.loading && <div className="p-4"><LoadingState rows={4} /></div>}
                        {accounts.error && <div className="p-4"><ErrorState message={accounts.error} onRetry={accounts.reload} /></div>}
                        {accounts.data && !accounts.loading && (
                            list.length === 0 ? (
                                <div className="p-4">
                                    <EmptyState title={t("balances.emptyTitle")} hint={t("balances.emptyHint")} />
                                </div>
                            ) : (
                                <ul className="divide-y divide-rule">
                                    {list.map((a) => {
                                        const balance = Number(a.balance);
                                        const debt = a.type === "credit_card" && balance < 0;
                                        return (
                                            <li key={a.id} className={`flex flex-wrap items-baseline gap-x-4 gap-y-1 px-4 py-3.5 ${editId === a.id ? "bg-paper-2" : ""}`}>
                                                <div className="min-w-0 flex-1">
                                                    <Link href={`/transactions?hesap=${a.id}`} className="group inline-flex items-baseline gap-1.5 font-medium text-ink hover:underline">
                                                        {a.name}
                                                        <ArrowRight size={13} className="text-ink-3 opacity-0 transition-opacity group-hover:opacity-100" aria-hidden />
                                                    </Link>
                                                    <span className="mt-0.5 flex items-center gap-2 text-xs text-ink-3">
                                                        {t(`types.${TYPE_KEYS[a.type]}`)} · {a.currency}
                                                        {debt && <Tag tone="bad">{t("balances.debt")}</Tag>}
                                                    </span>
                                                </div>
                                                <span className="text-right">
                                                    <span className={`figures block font-serif text-lg font-semibold ${balance < 0 ? "text-danger" : "text-ink"}`}>
                                                        {signed(balance, a.currency)}
                                                    </span>
                                                    {Number(a.upcoming) !== 0 && (
                                                        <span className="figures block text-xs text-ink-3" title={t("balances.upcomingHint")}>
                                                            {t("balances.upcoming", { amount: signed(a.upcoming, a.currency) })}
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="flex gap-0.5">
                                                    <button onClick={() => startEdit(a)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={t("balances.edit")}>
                                                        <Pencil size={15} aria-hidden /><span className="sr-only">{t("balances.editItem", { name: a.name })}</span>
                                                    </button>
                                                    <button onClick={() => removeAccount(a)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("balances.remove")}>
                                                        <Archive size={15} aria-hidden /><span className="sr-only">{t("balances.removeItem", { name: a.name })}</span>
                                                    </button>
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )
                        )}
                    </Sheet>

                    {archivedList.length > 0 && (
                        <Sheet title={t("archived.title")} id="arsiv">
                            <p className="px-4 pt-3 text-xs text-ink-3">{t("archived.note")}</p>
                            <ul className="divide-y divide-rule">
                                {archivedList.map((a) => (
                                    <li key={a.id} className="flex items-baseline gap-4 px-4 py-3 text-ink-2">
                                        <span className="min-w-0 flex-1 truncate">{a.name}</span>
                                        <span className="figures text-sm">{signed(a.balance, a.currency)}</span>
                                        <button onClick={() => restoreAccount(a)} className="inline-flex items-center gap-1 rounded-[3px] p-1.5 text-xs text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <ArchiveRestore size={15} aria-hidden />{t("archived.restore")}<span className="sr-only">: {a.name}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </Sheet>
                    )}

                    <Sheet title={t("transfers.title")} id="transferler">
                        {transfers.loading && <div className="p-4"><LoadingState rows={3} /></div>}
                        {transfers.error && <div className="p-4"><ErrorState message={transfers.error} onRetry={transfers.reload} /></div>}
                        {transfers.data && !transfers.loading && (
                            transfers.data.length === 0 ? (
                                <p className="p-4 text-sm text-ink-2">{t("transfers.empty")}</p>
                            ) : (
                                <ul className="margin-rule pl-3">
                                    {transfers.data.map((tr) => (
                                        <li key={tr.id} className="flex items-baseline gap-3 border-b border-rule py-2.5 pr-4 pl-4 last:border-0">
                                            <span className="figures w-16 shrink-0 text-xs text-ink-3">{formatDate(tr.date, locale).replace(/,? \d{4}$/, "")}</span>
                                            <span className="min-w-0 flex-1">
                                                <span className={`block text-sm text-ink ${tr.to_currency === tr.currency ? "truncate" : "break-words"}`}>{tr.from_account} → {tr.to_account}</span>
                                                {tr.description && <span className="block truncate text-xs text-ink-3">{tr.description}</span>}
                                            </span>
                                            <span className="figures shrink-0 text-right text-sm text-ink">
                                                {money(tr.amount, tr.currency)}
                                                {tr.to_currency !== tr.currency && <span className="block">→ {money(tr.to_amount, tr.to_currency)}</span>}
                                            </span>
                                            {tr.autosave_goal_id != null ? (
                                                // Otomatik birikimin transferi tek başına silinmez; hedeften geri alınır (ADR 0032).
                                                <Link href="/goals" className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={t("transfers.autosaveHint")}>
                                                    <Repeat size={15} aria-hidden /><span className="sr-only">{t("transfers.autosave")}: {t("transfers.autosaveHint")}</span>
                                                </Link>
                                            ) : (
                                                <button onClick={() => removeTransfer(tr)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("transfers.delete")}>
                                                    <Trash2 size={15} aria-hidden /><span className="sr-only">{t("transfers.deleteItem")}</span>
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )
                        )}
                    </Sheet>
                </div>

                <aside className="space-y-8">
                    <form onSubmit={submitTransfer} className="space-y-4" aria-labelledby="transfer-baslik">
                        <h2 id="transfer-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{t("transferForm.title")}</h2>
                        {list.length < 2 ? (
                            <p className="text-sm text-ink-2">{t("transferForm.needTwo")}</p>
                        ) : (
                            <>
                                <label className={labelClass}>{t("transferForm.from")}
                                    <select name="from_account_id" value={transferForm.from_account_id} onChange={changeTransfer} required className={fieldClass}>
                                        <option value="">{t("transferForm.chooseAccount")}</option>
                                        {list.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                    </select>
                                </label>
                                <label className={labelClass}>{t("transferForm.to")}
                                    <select name="to_account_id" value={toAccountId} onChange={changeTransfer} required className={fieldClass} disabled={!from}>
                                        <option value="">{from ? t("transferForm.chooseAccount") : t("transferForm.chooseFromFirst")}</option>
                                        {targets.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                    </select>
                                </label>
                                <label className={labelClass}>{from ? t("transferForm.amountWithCurrency", { currency: from.currency }) : t("transferForm.amount")}
                                    <input name="amount" type="text" inputMode="decimal" pattern={AMOUNT_PATTERN} value={transferForm.amount} onChange={changeTransfer} required placeholder="0.00" className={`${fieldClass} figures`} />
                                </label>
                                {exchange && (
                                    <label className={labelClass}>{t("transferForm.toAmount", { currency: to.currency })}
                                        <input name="to_amount" type="text" inputMode="decimal" pattern={AMOUNT_PATTERN} value={transferForm.to_amount} onChange={changeTransfer} required placeholder="0.00" className={`${fieldClass} figures`} />
                                        <span className="mt-1 block text-xs font-normal text-ink-3">{t("transferForm.toAmountHint")}</span>
                                    </label>
                                )}
                                <label className={labelClass}>{t("transferForm.date")}
                                    <input name="date" type="date" value={transferForm.date} onChange={changeTransfer} required className={fieldClass} />
                                </label>
                                <label className={labelClass}>{t("transferForm.note")} <span className="font-normal text-ink-3">{t("transferForm.optional")}</span>
                                    <input name="description" value={transferForm.description} onChange={changeTransfer} maxLength={255} className={fieldClass} />
                                </label>
                                <Button type="submit" disabled={saving !== null} className="w-full">
                                    {saving === "transfer" ? t("transferForm.submitting") : t("transferForm.submit")}
                                </Button>
                            </>
                        )}
                    </form>

                    <form onSubmit={submitAccount} className="space-y-4" aria-labelledby="hesap-baslik">
                        <h2 id="hesap-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">
                            {editId ? t("accountForm.editTitle") : t("accountForm.createTitle")}
                        </h2>
                        <label className={labelClass}>{t("accountForm.name")}
                            <input name="name" value={accountForm.name} onChange={changeAccount} required maxLength={60} placeholder={t("accountForm.namePlaceholder")} className={fieldClass} />
                        </label>
                        <label className={labelClass}>{t("accountForm.type")}
                            <select name="type" value={accountForm.type} onChange={changeAccount} className={fieldClass}>
                                {(Object.keys(TYPE_KEYS) as AccountType[]).map((type) => <option key={type} value={type}>{t(`types.${TYPE_KEYS[type]}`)}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("accountForm.currency")}
                            <select name="currency" value={accountForm.currency} onChange={changeAccount} disabled={editId !== null} className={fieldClass}>
                                {CURRENCIES.map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                            {editId !== null && <span className="mt-1 block text-xs font-normal text-ink-3">{t("accountForm.currencyLocked")}</span>}
                        </label>
                        <label className={labelClass}>{t("accountForm.openingBalance")}
                            <input name="opening_balance" type="text" inputMode="decimal" pattern={`-?(${AMOUNT_PATTERN})`} value={accountForm.opening_balance} onChange={changeAccount} placeholder="0.00" className={`${fieldClass} figures`} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("accountForm.openingBalanceHint")}</span>
                        </label>
                        <label className={labelClass}>{t("accountForm.cardLastFour")}
                            <input name="card_last_four" type="text" inputMode="numeric" pattern="[0-9]{4}" maxLength={4} autoComplete="off" value={accountForm.card_last_four} onChange={changeAccount} placeholder="1234" className={`${fieldClass} figures w-28`} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("accountForm.cardLastFourHint")}</span>
                        </label>
                        {accountForm.type === "credit_card" && (
                            <fieldset className="space-y-4 border-l-2 border-accent/40 pl-3">
                                <legend className="text-xs font-semibold tracking-wide text-ink-2 uppercase">{t("accountForm.cardTitle")}</legend>
                                <div className="grid grid-cols-2 gap-3">
                                    <label className={labelClass}>{t("accountForm.statementDay")}
                                        <input name="statement_day" type="number" min={1} max={31} value={accountForm.statement_day} onChange={changeAccount} placeholder="15" className={`${fieldClass} figures`} />
                                    </label>
                                    <label className={labelClass}>{t("accountForm.paymentDueDays")}
                                        <input name="payment_due_days" type="number" min={1} max={31} value={accountForm.payment_due_days} onChange={changeAccount} className={`${fieldClass} figures`} />
                                    </label>
                                </div>
                                <span className="-mt-2 block text-xs font-normal text-ink-3">{t("accountForm.statementDayHint")}</span>
                                <label className={labelClass}>{t("accountForm.dueShift")}
                                    <select name="due_shift" value={accountForm.due_shift} onChange={changeAccount} className={fieldClass}>
                                        {(["none", "after"] as const).map((s) => <option key={s} value={s}>{t(`accountForm.dueShiftOptions.${s}`)}</option>)}
                                    </select>
                                </label>
                                <label className={labelClass}>{t("accountForm.creditLimit")}
                                    <input name="credit_limit" type="text" inputMode="decimal" pattern={AMOUNT_PATTERN} value={accountForm.credit_limit} onChange={changeAccount} placeholder="0.00" className={`${fieldClass} figures`} />
                                </label>
                            </fieldset>
                        )}
                        <div className="flex gap-2">
                            <Button type="submit" disabled={saving !== null} className="flex-1">
                                {saving === "account" ? t("accountForm.saving") : editId ? t("accountForm.save") : t("accountForm.create")}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={resetAccount}>{t("accountForm.cancel")}</Button>}
                        </div>
                    </form>
                </aside>
            </div>
        </div>
    );
};

export default Accounts;
