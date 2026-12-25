"use client";

import React, { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { MessageSquareText, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, hasFieldError, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, Category, SmsPattern, SmsPreviewItem } from "@/api/types";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney } from "@/utils/format";
import { splitMessages, takeSharedText } from "@/utils/shareInbox";
import { normalizeAmountInput } from "@/utils/amountInput";
import { isMoneyHidden } from "@/utils/privacy";
import { privateText } from "@/utils/privateText";

/** Sunucudaki PreviewSmsRequest::MAX_MESSAGES ile aynı. */
const MAX_MESSAGES = 50;
/** Bu güvenin altında alan "kontrol edin" diye işaretlenir. */
const LOW_CONFIDENCE = 0.7;

/** Kalem başına kullanıcı seçimi. Boş metin "seçilmedi" demektir. */
type Pick = {
    include: boolean;
    type: string;
    amountIndex: string;
    manualAmount: string;
    account: string;
    category: string;
    date: string;
    description: string;
    merchant: string;
};

type Loaded = { asOf: number; messages: string[]; items: SmsPreviewItem[]; picks: Record<number, Pick> };

type Missing = SmsPreviewItem["missing"][number];

const SELECTABLE = new Set<SmsPreviewItem["status"]>(["ready", "needs_input"]);

const REASONS = ["otp", "invalid_text", "too_long", "empty", "declined", "info", "card_payment", "cash_withdrawal", "reversal_unmatched", "reversal_installment", "recorded", "batch"] as const;
type Reason = (typeof REASONS)[number];
const isReason = (reason: string | null): reason is Reason => reason !== null && (REASONS as readonly string[]).includes(reason);

function initialPick(item: SmsPreviewItem): Pick {
    return {
        // Olası tekrar kendiliğinden seçilmez; kullanıcı bilerek işaretler.
        include: item.status === "ready" && !item.possible_duplicate,
        type: item.type ?? "",
        amountIndex: item.amount_index === null ? "" : String(item.amount_index),
        manualAmount: "",
        account: item.account_id === null ? "" : String(item.account_id),
        category: item.category_id === null ? "" : String(item.category_id),
        date: item.date ?? "",
        description: item.description ?? "",
        merchant: item.merchant_group === null ? "" : String(item.merchant_group),
    };
}

export default function SmsPage() {
    const t = useTranslations("sms");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const router = useRouter();
    const invalidate = useInvalidate();

    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    // Kayıt yeni kalıp öğretir; "ledger" tazelenince liste de tazelenir.
    const patterns = useApi(["ledger", "sms-patterns"], async () => unwrap<SmsPattern[]>(await api.get("/sms-patterns")));

    const [text, setText] = useState("");
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [reading, setReading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [done, setDone] = useState<{ recorded: number; installments: number; reversed: number } | null>(null);
    const submitKey = useRef(newIdempotencyKey());

    const accountList = (accounts.data ?? []).filter((a) => !a.archived);
    const accountById = (id: string) => accountList.find((a) => String(a.id) === id);
    const parts = splitMessages(text);
    // Okunan SMS gizlilik modunda tutarsız gösterilir; gizli metin düzenlenemez.
    const masked = isMoneyHidden() && (reading || loaded !== null);

    const runPreview = async (messages: string[]) => {
        if (messages.length === 0) return;
        setReading(true);
        setDone(null);
        try {
            const { as_of: asOf, items } = unwrap<{ as_of: number; items: SmsPreviewItem[] }>(await api.post("/sms/preview", { messages }));
            setLoaded({ asOf, messages, items, picks: Object.fromEntries(items.map((i) => [i.index, initialPick(i)])) });
            submitKey.current = newIdempotencyKey();
        } catch (err) {
            setLoaded(null);
            toast.error(errorMessage(err, t("input.failed")));
        } finally {
            setReading(false);
        }
    };

    // Paylaş menüsünden gelindiyse metni bir kez al, adresten işareti kaldır ve oku.
    const sharedOnce = useRef(false);
    useEffect(() => {
        if (sharedOnce.current || new URLSearchParams(window.location.search).get("shared") !== "1") return;
        sharedOnce.current = true;
        router.replace("/sms");
        void takeSharedText()
            .catch(() => null)
            .then((shared) => {
                if (!shared) return;
                setText(shared);
                toast.success(t("input.shared"));
                void runPreview(splitMessages(shared).slice(0, MAX_MESSAGES));
            });
        // runPreview her çizimde yenilenir; paylaşım yalnızca ilk açılışta okunur.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const setPick = (index: number, patch: Partial<Pick>) =>
        setLoaded((l) => (l ? { ...l, picks: { ...l.picks, [index]: { ...l.picks[index], ...patch } } } : l));

    /** Seçime göre hâlâ eksik olan alanlar (sunucunun `missing` listesiyle aynı kurallar). */
    const missingOf = (item: SmsPreviewItem, pick: Pick): Missing[] => {
        const out: Missing[] = [];
        const account = accountById(pick.account);
        if (!account) out.push("account");
        if (item.action === "reverse") return out;
        if (!pick.category) out.push("category");
        if (!pick.type) out.push("type");
        if (pick.manualAmount.trim() === "") {
            const chosen = item.amounts.find((a) => String(a.index) === pick.amountIndex);
            if (!chosen) out.push("amount");
            else if (account && chosen.currency !== account.currency) out.push("currency");
        }
        return out;
    };

    const items = loaded?.items ?? [];
    const selectable = items.filter((i) => SELECTABLE.has(i.status));
    const selected = selectable.filter((i) => loaded?.picks[i.index]?.include);
    const incomplete = selected.filter((i) => missingOf(i, loaded!.picks[i.index]).length > 0).length;

    const submit = async () => {
        if (!loaded) return;
        setSaving(true);
        const payload = {
            as_of: loaded.asOf,
            items: selected.map((item) => {
                const p = loaded.picks[item.index];
                const manual = p.manualAmount.trim();
                return {
                    message: loaded.messages[item.index],
                    action: item.action ?? "record",
                    account_id: Number(p.account),
                    category_id: p.category ? Number(p.category) : null,
                    date: p.date,
                    // İptalde önizlemede gösterilen harcama silinir; sunucu yeniden aramaz.
                    ...(item.action === "reverse" && item.reversal_of && { reversal_of: item.reversal_of.transaction_id }),
                    ...(item.action !== "reverse" && {
                        type: p.type || null,
                        ...(manual !== "" ? { amount: normalizeAmountInput(manual) } : { amount_index: Number(p.amountIndex) }),
                        ...(p.merchant !== "" && { merchant_group: Number(p.merchant) }),
                        description: p.description.trim() || null,
                    }),
                };
            }),
        };
        try {
            const res = unwrap<{ recorded: number; installments: number; reversed: number }>(
                await api.post("/sms/commit", payload, idempotent(submitKey.current)),
            );
            submitKey.current = newIdempotencyKey();
            toast.success(t("summary.done", res));
            setDone(res);
            setLoaded(null);
            setText("");
            await invalidate("ledger");
        } catch (err) {
            const stale = hasFieldError(err, "as_of");
            toast.error(errorMessage(err, t("summary.failed")), stale ? { duration: 10_000 } : undefined);
            // Bu arada aynı kayıt eklenmiş: SMS'ler yeniden okunur, seçimi kullanıcı yeniden onaylar.
            if (stale) void runPreview(loaded.messages);
        } finally {
            setSaving(false);
        }
    };

    const removePattern = async (pattern: SmsPattern) => {
        if (!window.confirm(t("patterns.confirmDelete"))) return;
        try {
            await api.delete(`/sms-patterns/${pattern.id}`);
            toast.success(t("patterns.deleted"));
            await patterns.reload();
        } catch (err) {
            toast.error(errorMessage(err, t("patterns.failed")));
        }
    };

    if (accounts.loading) return <LoadingState rows={4} />;
    if (accounts.error) return <ErrorState message={accounts.error} onRetry={accounts.reload} />;

    return (
        <div className="settle">
            <PageHeader title={t("title")} note={t("note")} />

            <div className="space-y-8">
                <Sheet title={t("input.title")} id="sms">
                    <div className="space-y-3 p-4">
                        <label className={labelClass}>{t("input.label")}
                            <textarea
                                value={privateText(text, masked)}
                                readOnly={masked}
                                onChange={(e) => setText(e.target.value)}
                                rows={6}
                                maxLength={MAX_MESSAGES * 1100}
                                spellCheck={false}
                                autoComplete="off"
                                placeholder={t("input.placeholder")}
                                className={`${fieldClass} font-mono text-sm`}
                            />
                        </label>
                        <p className="text-xs text-ink-3">{t("input.hint", { max: MAX_MESSAGES })}</p>
                        {parts.length > MAX_MESSAGES && (
                            <p className="text-sm text-danger" role="status">{t("input.tooMany", { count: parts.length, max: MAX_MESSAGES })}</p>
                        )}
                        <div className="flex flex-wrap items-center gap-3">
                            <Button onClick={() => runPreview(parts.slice(0, MAX_MESSAGES))} disabled={reading || saving || parts.length === 0}>
                                <MessageSquareText size={16} aria-hidden />
                                {reading ? t("input.reading") : t("input.preview")}
                            </Button>
                            {(text || loaded) && (
                                <button type="button" onClick={() => { setText(""); setLoaded(null); }} className="text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                    {t("input.clear")}
                                </button>
                            )}
                        </div>
                        <p className="text-xs text-ink-3">{t("input.share")}</p>
                    </div>
                    {done && !loaded && (
                        <div className="flex flex-wrap items-center gap-3 border-t border-rule px-4 py-3 text-sm" role="status">
                            <span className="font-medium text-ink">{t("summary.done", done)}</span>
                            <Link href="/transactions" className="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{t("summary.seeTransactions")}</Link>
                        </div>
                    )}
                </Sheet>

                {loaded && (
                    <Sheet title={t("items.title")} id="okunanlar">
                        <ol className="divide-y divide-rule">
                            {items.map((item) => (
                                <SmsItem
                                    key={item.index}
                                    item={item}
                                    pick={loaded.picks[item.index]}
                                    missing={SELECTABLE.has(item.status) ? missingOf(item, loaded.picks[item.index]) : []}
                                    accounts={accountList}
                                    categories={categories.data ?? []}
                                    locale={locale}
                                    onChange={(patch) => setPick(item.index, patch)}
                                />
                            ))}
                        </ol>
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-rule-strong px-4 py-3">
                            <p className="text-sm text-ink-2" aria-live="polite">
                                <span className="font-medium text-ink">{t("summary.selected", { count: selected.length })}</span>
                            </p>
                            <Button onClick={submit} disabled={saving || reading || selected.length === 0 || incomplete > 0}>
                                {saving ? t("summary.saving") : t("summary.save")}
                            </Button>
                        </div>
                    </Sheet>
                )}

                <Sheet title={t("patterns.title")} id="bicimler">
                    <p className="px-4 pt-3 text-xs text-ink-3">{t("patterns.note")}</p>
                    {patterns.error ? (
                        <div className="p-4"><ErrorState message={patterns.error} onRetry={patterns.reload} /></div>
                    ) : (patterns.data ?? []).length === 0 ? (
                        <p className="p-4 text-sm text-ink-2">{patterns.loading ? "…" : t("patterns.empty")}</p>
                    ) : (
                        <ul className="divide-y divide-rule">
                            {(patterns.data ?? []).map((p) => (
                                <li key={p.id} className="flex items-center gap-3 px-4 py-2.5 text-sm">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-ink">{t(`items.class.${p.class}`)}</p>
                                        <p className="text-xs text-ink-3">
                                            {t("patterns.uses", { count: p.uses })}
                                            {p.last_used_at && <> · {formatDate(p.last_used_at.slice(0, 10), locale)}</>}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => removePattern(p)}
                                        aria-label={t("patterns.delete")}
                                        title={t("patterns.delete")}
                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-danger"
                                    >
                                        <Trash2 size={16} aria-hidden />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Sheet>
            </div>
        </div>
    );
}

const STATUS_TONE: Record<SmsPreviewItem["status"], "plain" | "good" | "bad" | "accent"> = {
    ready: "good",
    needs_input: "accent",
    duplicate: "plain",
    ignored: "plain",
    rejected: "bad",
};

function SmsItem({ item, pick, missing, accounts, categories, locale, onChange }: {
    item: SmsPreviewItem;
    pick: Pick;
    missing: Missing[];
    accounts: Account[];
    categories: Category[];
    locale: string;
    onChange: (patch: Partial<Pick>) => void;
}) {
    const t = useTranslations("sms");
    const selectable = SELECTABLE.has(item.status);
    const account = accounts.find((a) => String(a.id) === pick.account);
    const chosen = item.amounts.find((a) => String(a.index) === pick.amountIndex);
    const mismatch = !!account && !!chosen && chosen.currency !== account.currency;
    const low = item.confidence !== null && Math.min(item.confidence.class, item.confidence.amount, item.confidence.merchant) < LOW_CONFIDENCE;
    const reverse = item.action === "reverse";
    const field = (key: string) => `sms-${item.index}-${key}`;

    return (
        <li className={`space-y-3 px-4 py-4 ${selectable && !pick.include ? "opacity-70" : ""}`}>
            <div className="flex flex-wrap items-center gap-2 text-sm">
                {selectable && (
                    <label className="flex items-center gap-2 text-ink-2">
                        <input
                            type="checkbox"
                            checked={pick.include}
                            onChange={(e) => onChange({ include: e.target.checked })}
                            aria-label={`${t("items.include")}: #${item.index + 1}`}
                            className="accent-accent"
                        />
                    </label>
                )}
                <span className="figures text-xs text-ink-3">#{item.index + 1}</span>
                <Tag tone={STATUS_TONE[item.status]}>{t(`items.status.${item.status}`)}</Tag>
                {item.class && <span className="text-ink">{t(`items.class.${item.class}`)}</span>}
                {item.from_pattern && <span className="text-xs text-ink-3">· {t("items.fromPattern")}</span>}
                {selectable && low && <span className="text-xs text-danger">· {t("items.lowConfidence")}</span>}
            </div>

            {isReason(item.reason) && !selectable && (
                <p className="text-sm text-ink-2">
                    {t(`items.reason.${item.reason}`)}
                    {item.reason === "reversal_installment" && (
                        <>
                            {" "}
                            <Link href="/cards" className="underline decoration-rule-strong underline-offset-2 hover:text-ink">{t("items.openPlans")}</Link>
                        </>
                    )}
                </p>
            )}

            {selectable && (
                <>
                    {item.reversal_of && (
                        <p className="text-sm text-ink-2">
                            {t("items.reversal", {
                                date: formatDate(item.reversal_of.date, locale),
                                description: item.reversal_of.description ?? "—",
                                amount: formatMoney(item.reversal_of.amount, account?.currency ?? item.currency ?? "TRY", locale),
                            })}
                        </p>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label className={labelClass} htmlFor={field("account")}>{t("items.account")}
                            <select id={field("account")} value={pick.account} onChange={(e) => onChange({ account: e.target.value })} className={fieldClass}>
                                <option value="">{t("items.chooseAccount")}</option>
                                {accounts.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                            </select>
                            {item.account_match && (
                                <span className="mt-1 block text-xs font-normal text-ink-3">{t(`items.accountMatch.${item.account_match}`, { last4: item.card_last_four ?? "" })}</span>
                            )}
                        </label>
                        <label className={labelClass} htmlFor={field("date")}>{t("items.date")}
                            <input id={field("date")} type="date" value={pick.date} onChange={(e) => onChange({ date: e.target.value })} className={fieldClass} />
                            {item.date_guessed && <span className="mt-1 block text-xs font-normal text-ink-3">{t("items.dateGuessed")}</span>}
                        </label>
                        {!reverse && (
                            <>
                                <label className={labelClass} htmlFor={field("type")}>{t("items.type")}
                                    <select id={field("type")} value={pick.type} onChange={(e) => onChange({ type: e.target.value })} className={fieldClass} disabled={item.action === "installment"}>
                                        <option value="">{t("items.chooseType")}</option>
                                        <option value="expense">{t("items.expense")}</option>
                                        <option value="income">{t("items.income")}</option>
                                    </select>
                                </label>
                                <label className={labelClass} htmlFor={field("category")}>{t("items.category")}
                                    <select id={field("category")} value={pick.category} onChange={(e) => onChange({ category: e.target.value })} className={fieldClass}>
                                        <option value="">{t("items.chooseCategory")}</option>
                                        {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                    {item.category_source && String(item.category_id) === pick.category && (
                                        <span className="mt-1 block text-xs font-normal text-ink-3">{t(`items.categorySource.${item.category_source}`)}</span>
                                    )}
                                </label>
                                <label className={labelClass} htmlFor={field("amount")}>{t("items.amount")}
                                    <select id={field("amount")} value={pick.amountIndex} onChange={(e) => onChange({ amountIndex: e.target.value })} className={`${fieldClass} figures`}>
                                        <option value="">—</option>
                                        {item.amounts.map((a) => (
                                            <option key={a.index} value={a.index}>
                                                {formatMoney(a.amount, a.currency, locale)}{a.excluded ? ` (${t("items.excluded")})` : ""}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {(mismatch || pick.manualAmount !== "" || item.amounts.length === 0) && (
                                    <label className={labelClass} htmlFor={field("manual")}>{t("items.amountManual")}
                                        <input
                                            id={field("manual")}
                                            inputMode="decimal"
                                            value={pick.manualAmount}
                                            onChange={(e) => onChange({ manualAmount: e.target.value.replace(/[^0-9.,]/g, "").slice(0, 16) })}
                                            className={`${fieldClass} figures`}
                                        />
                                        {mismatch && chosen && account && (
                                            <span className="mt-1 block text-xs font-normal text-danger">{t("items.currencyMismatch", { currency: chosen.currency, account: account.currency })}</span>
                                        )}
                                    </label>
                                )}
                                {item.merchants.length > 0 && (
                                    <label className={labelClass} htmlFor={field("merchant")}>{t("items.merchant")}
                                        <select
                                            id={field("merchant")}
                                            value={pick.merchant}
                                            onChange={(e) => {
                                                const next = item.merchants.find((m) => String(m.index) === e.target.value);
                                                onChange({ merchant: e.target.value, ...(next && { description: next.text }) });
                                            }}
                                            className={fieldClass}
                                        >
                                            <option value="">—</option>
                                            {item.merchants.map((m) => <option key={m.index} value={m.index}>{m.text}</option>)}
                                        </select>
                                    </label>
                                )}
                                <label className={`${labelClass} sm:col-span-2`} htmlFor={field("description")}>{t("items.description")}
                                    <input id={field("description")} value={pick.description} maxLength={255} onChange={(e) => onChange({ description: e.target.value })} className={fieldClass} />
                                </label>
                            </>
                        )}
                    </div>
                    <div className="space-y-1 text-xs">
                        {item.installment_count !== null && <p className="text-ink-2">{t("items.installments", { count: item.installment_count })}</p>}
                        {item.possible_duplicate && <p className="text-danger">{t("items.possibleDuplicate")}</p>}
                        {pick.include && missing.length > 0 && (
                            <p className="text-danger">{t("items.missing", { fields: missing.map((m) => t(`items.fields.${m}`)).join(", ") })}</p>
                        )}
                    </div>
                </>
            )}
        </li>
    );
}
