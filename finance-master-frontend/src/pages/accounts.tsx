import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { ArrowRight, Archive, Pencil, Trash2 } from "lucide-react";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "../api/axios";
import type { Account, AccountType, Transfer } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "../components/ui";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { formatDate, formatMoney, isoDate } from "../utils/format";

const TYPE_LABELS: Record<AccountType, string> = {
    bank: "Banka",
    cash: "Nakit",
    credit_card: "Kredi kartı",
    savings: "Birikim",
};

const CURRENCIES = ["TRY", "USD", "EUR"] as const;

const emptyAccount = (currency: string) => ({ name: "", type: "bank" as AccountType, currency, opening_balance: "" });
const emptyTransfer = () => ({ from_account_id: "", to_account_id: "", amount: "", date: isoDate(new Date()), description: "" });

type Totals = Record<string, number>;

const Accounts = () => {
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

    const accounts = useApi(async () => unwrap<Account[]>(await api.get("/accounts")));
    const transfers = useApi(async () => unwrap<Transfer[]>(await api.get("/transfers")));

    const list = accounts.data ?? [];
    const from = list.find((a) => String(a.id) === transferForm.from_account_id);
    const targets = list.filter((a) => a.id !== from?.id && (!from || a.currency === from.currency));

    // Gönderen hesap seçilince alıcı listesi aynı para birimine daralır.
    useEffect(() => {
        if (transferForm.to_account_id && !targets.some((a) => String(a.id) === transferForm.to_account_id)) {
            setTransferForm((f) => ({ ...f, to_account_id: "" }));
        }
    }, [targets, transferForm.to_account_id]);

    const totals = list.reduce<Totals>((acc, a) => {
        acc[a.currency] = (acc[a.currency] ?? 0) + Number(a.balance);
        return acc;
    }, {});

    const money = (v: number | string, cur: string) => formatMoney(Math.abs(Number(v)), cur, locale);
    const signed = (v: number | string, cur: string) => `${Number(v) < 0 ? "−" : ""}${money(v, cur)}`;

    const reloadAll = () => Promise.all([accounts.reload(), transfers.reload()]);

    const resetAccount = () => { setAccountForm(emptyAccount(currency)); setEditId(null); };

    const submitAccount = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving("account");
        const payload = {
            name: accountForm.name.trim(),
            type: accountForm.type,
            opening_balance: accountForm.opening_balance.trim().replace(",", ".") || "0",
            ...(editId ? {} : { currency: accountForm.currency }),
        };
        try {
            if (editId) {
                await api.put(`/accounts/${editId}`, payload);
                toast.success("Hesap güncellendi.");
            } else {
                await api.post("/accounts", payload, idempotent(accountKey.current));
                accountKey.current = newIdempotencyKey();
                toast.success("Hesap açıldı.");
            }
            resetAccount();
            await accounts.reload();
        } catch (err) {
            toast.error(errorMessage(err, editId ? "Hesap güncellenemedi." : "Hesap açılamadı."));
        } finally {
            setSaving(null);
        }
    };

    const startEdit = (a: Account) => {
        setAccountForm({ name: a.name, type: a.type, currency: a.currency, opening_balance: a.opening_balance });
        setEditId(a.id);
    };

    const removeAccount = async (a: Account) => {
        if (!window.confirm(`"${a.name}" hesabını kaldırmak istediğine emin misin? Hareketi varsa silinmez, arşivlenir.`)) return;
        try {
            const res = await api.delete<{ message: string; result: "archived" | "deleted" }>(`/accounts/${a.id}`);
            toast.success(res.data.message);
            if (editId === a.id) resetAccount();
            await accounts.reload();
        } catch (err) {
            toast.error(errorMessage(err, "Hesap kaldırılamadı."));
        }
    };

    const submitTransfer = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving("transfer");
        const payload = {
            from_account_id: Number(transferForm.from_account_id),
            to_account_id: Number(transferForm.to_account_id),
            // Metin olarak gider: kayan nokta yuvarlaması kuruşu bozmaz.
            amount: transferForm.amount.trim().replace(",", "."),
            date: transferForm.date,
            description: transferForm.description.trim() || null,
        };
        try {
            await api.post("/transfers", payload, idempotent(transferKey.current));
            transferKey.current = newIdempotencyKey();
            toast.success("Transfer yapıldı.");
            setTransferForm(emptyTransfer());
            await reloadAll();
        } catch (err) {
            toast.error(errorMessage(err, "Transfer yapılamadı."));
        } finally {
            setSaving(null);
        }
    };

    const removeTransfer = async (t: Transfer) => {
        if (!window.confirm("Bu transferi silmek istediğine emin misin? İki hesabın bakiyesi de geri döner.")) return;
        try {
            await api.delete(`/transfers/${t.id}`);
            toast.success("Transfer silindi.");
            await reloadAll();
        } catch (err) {
            toast.error(errorMessage(err, "Transfer silinemedi."));
        }
    };

    const changeAccount = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setAccountForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const changeTransfer = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setTransferForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    return (
        <div className="settle">
            <PageHeader
                title="Hesaplar"
                note="Paranın durduğu yerler. Bakiye açılış tutarına gelir, gider ve transferler eklenerek hesaplanır; elle yazılmaz."
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="space-y-8">
                    <Sheet
                        title="Bakiye defteri"
                        id="bakiyeler"
                        aside={
                            Object.keys(totals).length > 0 && (
                                <span className="figures text-sm text-ink-2">
                                    {Object.entries(totals).map(([cur, v], i) => (
                                        <span key={cur}>{i > 0 && " · "}<span className={v < 0 ? "text-danger" : "text-ink"}>{signed(v, cur)}</span></span>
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
                                    <EmptyState title="Henüz hesap yok" hint="İlk kaydını yazdığında bir ana hesap kendiliğinden açılır; istersen şimdi kendin aç." />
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
                                                        {TYPE_LABELS[a.type]} · {a.currency}
                                                        {debt && <Tag tone="bad">Borç</Tag>}
                                                    </span>
                                                </div>
                                                <span className={`figures text-right font-serif text-lg font-semibold ${balance < 0 ? "text-danger" : "text-ink"}`}>
                                                    {signed(balance, a.currency)}
                                                </span>
                                                <span className="flex gap-0.5">
                                                    <button onClick={() => startEdit(a)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title="Düzenle">
                                                        <Pencil size={15} aria-hidden /><span className="sr-only">Düzenle: {a.name}</span>
                                                    </button>
                                                    <button onClick={() => removeAccount(a)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title="Kaldır">
                                                        <Archive size={15} aria-hidden /><span className="sr-only">Kaldır: {a.name}</span>
                                                    </button>
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )
                        )}
                    </Sheet>

                    <Sheet title="Son transferler" id="transferler">
                        {transfers.loading && <div className="p-4"><LoadingState rows={3} /></div>}
                        {transfers.error && <div className="p-4"><ErrorState message={transfers.error} onRetry={transfers.reload} /></div>}
                        {transfers.data && !transfers.loading && (
                            transfers.data.length === 0 ? (
                                <p className="p-4 text-sm text-ink-2">Henüz transfer yok. Hesaplar arası para aktarımı gelir ya da gider sayılmaz.</p>
                            ) : (
                                <ul className="margin-rule pl-3">
                                    {transfers.data.map((t) => (
                                        <li key={t.id} className="flex items-baseline gap-3 border-b border-rule py-2.5 pr-4 pl-4 last:border-0">
                                            <span className="figures w-16 shrink-0 text-xs text-ink-3">{formatDate(t.date, locale).replace(/ \d{4}$/, "")}</span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm text-ink">{t.from_account} → {t.to_account}</span>
                                                {t.description && <span className="block truncate text-xs text-ink-3">{t.description}</span>}
                                            </span>
                                            <span className="figures text-sm text-ink">{money(t.amount, t.currency)}</span>
                                            <button onClick={() => removeTransfer(t)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title="Sil">
                                                <Trash2 size={15} aria-hidden /><span className="sr-only">Transferi sil</span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )
                        )}
                    </Sheet>
                </div>

                <aside className="space-y-8">
                    <form onSubmit={submitTransfer} className="space-y-4" aria-labelledby="transfer-baslik">
                        <h2 id="transfer-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">Transfer yap</h2>
                        {list.length < 2 ? (
                            <p className="text-sm text-ink-2">Transfer için en az iki hesap gerekir.</p>
                        ) : (
                            <>
                                <label className={labelClass}>Nereden
                                    <select name="from_account_id" value={transferForm.from_account_id} onChange={changeTransfer} required className={fieldClass}>
                                        <option value="">Hesap seç</option>
                                        {list.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                    </select>
                                </label>
                                <label className={labelClass}>Nereye
                                    <select name="to_account_id" value={transferForm.to_account_id} onChange={changeTransfer} required className={fieldClass} disabled={!from}>
                                        <option value="">{from ? "Hesap seç" : "Önce gönderen hesabı seç"}</option>
                                        {targets.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                                    </select>
                                </label>
                                {from && targets.length === 0 && (
                                    <p className="text-xs text-ink-3">{from.currency} cinsinden başka hesap yok; farklı para birimleri arasında transfer yapılmaz.</p>
                                )}
                                <label className={labelClass}>Tutar{from ? ` (${from.currency})` : ""}
                                    <input name="amount" type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" value={transferForm.amount} onChange={changeTransfer} required placeholder="0.00" className={`${fieldClass} figures`} />
                                </label>
                                <label className={labelClass}>Tarih
                                    <input name="date" type="date" value={transferForm.date} onChange={changeTransfer} required className={fieldClass} />
                                </label>
                                <label className={labelClass}>Not <span className="font-normal text-ink-3">(isteğe bağlı)</span>
                                    <input name="description" value={transferForm.description} onChange={changeTransfer} maxLength={255} className={fieldClass} />
                                </label>
                                <Button type="submit" disabled={saving !== null} className="w-full">
                                    {saving === "transfer" ? "Aktarılıyor…" : "Transfer yap"}
                                </Button>
                            </>
                        )}
                    </form>

                    <form onSubmit={submitAccount} className="space-y-4" aria-labelledby="hesap-baslik">
                        <h2 id="hesap-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">
                            {editId ? "Hesabı düzenle" : "Hesap aç"}
                        </h2>
                        <label className={labelClass}>Ad
                            <input name="name" value={accountForm.name} onChange={changeAccount} required maxLength={60} placeholder="Örn. Maaş hesabı" className={fieldClass} />
                        </label>
                        <label className={labelClass}>Tür
                            <select name="type" value={accountForm.type} onChange={changeAccount} className={fieldClass}>
                                {(Object.keys(TYPE_LABELS) as AccountType[]).map((t) => <option key={t} value={t}>{TYPE_LABELS[t]}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>Para birimi
                            <select name="currency" value={accountForm.currency} onChange={changeAccount} disabled={editId !== null} className={fieldClass}>
                                {CURRENCIES.map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                            {editId !== null && <span className="mt-1 block text-xs font-normal text-ink-3">Geçmiş hareketler bu birimde kayıtlı; değiştirilemez.</span>}
                        </label>
                        <label className={labelClass}>Açılış bakiyesi
                            <input name="opening_balance" type="text" inputMode="decimal" pattern="-?\d+([.,]\d{1,2})?" value={accountForm.opening_balance} onChange={changeAccount} placeholder="0.00" className={`${fieldClass} figures`} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">Kredi kartı borcu için eksi yaz.</span>
                        </label>
                        <div className="flex gap-2">
                            <Button type="submit" disabled={saving !== null} className="flex-1">
                                {saving === "account" ? "Kaydediliyor…" : editId ? "Kaydet" : "Hesap aç"}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={resetAccount}>Vazgeç</Button>}
                        </div>
                    </form>
                </aside>
            </div>
        </div>
    );
};

export default Accounts;
