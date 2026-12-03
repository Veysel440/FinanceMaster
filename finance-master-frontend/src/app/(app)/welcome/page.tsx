"use client";

import React, { useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Check } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, AccountType, Category } from "@/api/types";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { isoDate } from "@/utils/format";

const STEPS = ["currency", "account", "entry", "budget"] as const;
type Step = (typeof STEPS)[number];

const CURRENCIES = ["TRY", "USD", "EUR"] as const;
const ACCOUNT_TYPES: AccountType[] = ["bank", "cash", "credit_card", "savings"];

/** Tutar alanı: virgül de kabul edilir, API'ye metin olarak gider. */
const normalizeAmount = (v: string) => v.trim().replace(",", ".");

/**
 * İlk giriş: para birimi → ilk hesap → ilk kayıt → ilk bütçe.
 * Her adım atlanabilir; atlanan adım sonradan ilgili sayfadan yapılır.
 */
export default function Welcome() {
    const t = useTranslations("onboarding");
    const { user, refreshUser } = useAuth();
    const router = useRouter();
    const invalidate = useInvalidate();

    const [step, setStep] = useState<Step>("currency");
    const [done, setDone] = useState<Set<Step>>(new Set());
    const [saving, setSaving] = useState(false);
    const accountKey = useRef(newIdempotencyKey());
    const entryKey = useRef(newIdempotencyKey());

    const [currency, setCurrency] = useState<string>(user?.currency ?? "TRY");
    const [account, setAccount] = useState({ name: "", type: "bank" as AccountType, opening_balance: "" });
    const [entry, setEntry] = useState({ type: "expense", amount: "", category_id: "", description: "" });
    const [budget, setBudget] = useState({ category_id: "", amount: "" });

    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const categoryList = categories.data ?? [];

    const index = STEPS.indexOf(step);
    const next = (completed?: Step) => {
        if (completed) setDone((d) => new Set(d).add(completed));
        if (index < STEPS.length - 1) setStep(STEPS[index + 1]);
        else router.push("/");
    };

    const run = async (fn: () => Promise<void>, fallback: string) => {
        setSaving(true);
        try {
            await fn();
        } catch (err) {
            toast.error(errorMessage(err, fallback));
        } finally {
            setSaving(false);
        }
    };

    const saveCurrency = (e: React.FormEvent) => {
        e.preventDefault();
        void run(async () => {
            await api.put("/settings", { currency, locale: user?.locale ?? "tr" });
            await refreshUser();
            next("currency");
        }, t("errors.generic"));
    };

    const saveAccount = (e: React.FormEvent) => {
        e.preventDefault();
        void run(async () => {
            await api.post(
                "/accounts",
                {
                    name: account.name.trim(),
                    type: account.type,
                    currency,
                    opening_balance: normalizeAmount(account.opening_balance) || "0",
                },
                idempotent(accountKey.current),
            );
            accountKey.current = newIdempotencyKey();
            await invalidate("ledger");
            next("account");
        }, t("errors.generic"));
    };

    const saveEntry = (e: React.FormEvent) => {
        e.preventDefault();
        void run(async () => {
            await api.post(
                "/transactions",
                {
                    type: entry.type,
                    amount: normalizeAmount(entry.amount),
                    category_id: Number(entry.category_id),
                    date: isoDate(new Date()),
                    description: entry.description.trim() || null,
                },
                idempotent(entryKey.current),
            );
            entryKey.current = newIdempotencyKey();
            await invalidate("ledger");
            next("entry");
        }, t("errors.generic"));
    };

    const saveBudget = (e: React.FormEvent) => {
        e.preventDefault();
        void run(async () => {
            await api.post("/budgets", {
                category_id: Number(budget.category_id),
                amount: normalizeAmount(budget.amount),
                month: isoDate(new Date()).slice(0, 7),
            });
            await invalidate("ledger");
            toast.success(t("finished"));
            next("budget");
        }, t("errors.generic"));
    };

    const skip = (
        <Button type="button" variant="link" onClick={() => next()}>
            {t("skip")}
        </Button>
    );

    const categoryOptions = (
        <>
            <option value="">{t("chooseCategory")}</option>
            {categoryList.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </>
    );

    return (
        <div className="settle mx-auto max-w-xl">
            <header className="border-b border-ink pb-3">
                <p className="text-sm text-ink-2">{t("eyebrow")}</p>
                <h1 className="font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] sm:text-[2.5rem]">
                    {user?.name ? t("title", { name: user.name.split(" ")[0] }) : t("titleAnonymous")}
                </h1>
                <p className="mt-1 text-sm text-ink-2">{t("intro")}</p>
            </header>

            {/* Adım göstergesi: defter kenarındaki numaralı satırlar */}
            <ol className="mt-6 grid grid-cols-4 gap-2" aria-label={t("progressLabel")}>
                {STEPS.map((s, i) => {
                    const current = s === step;
                    const finished = done.has(s);
                    return (
                        <li key={s} aria-current={current ? "step" : undefined}>
                            <span className={`block h-1 rounded-[1px] ${current ? "bg-accent" : finished ? "bg-ink" : "bg-rule-strong"}`} aria-hidden />
                            <span className={`mt-1.5 flex items-center gap-1 text-xs ${current ? "font-semibold text-ink" : "text-ink-3"}`}>
                                {finished ? <Check size={12} aria-hidden /> : <span className="figures">{i + 1}.</span>}
                                {t(`steps.${s}.short`)}
                                {finished && <span className="sr-only">{t("stepDone")}</span>}
                            </span>
                        </li>
                    );
                })}
            </ol>

            <section className="mt-8 rounded-[4px] border border-rule bg-sheet p-5 sm:p-6" aria-labelledby="adim-baslik">
                <h2 id="adim-baslik" className="font-serif text-xl font-semibold text-ink">{t(`steps.${step}.title`)}</h2>
                <p className="mt-1 text-sm text-ink-2">{t(`steps.${step}.hint`)}</p>

                {step === "currency" && (
                    <form onSubmit={saveCurrency} className="mt-5 space-y-5">
                        <fieldset>
                            <legend className="sr-only">{t("steps.currency.title")}</legend>
                            <div className="grid grid-cols-3 gap-2">
                                {CURRENCIES.map((c) => (
                                    <label
                                        key={c}
                                        className={`cursor-pointer rounded-[3px] border px-3 py-3 text-center transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                                            currency === c ? "border-ink bg-paper font-semibold text-ink" : "border-rule-strong text-ink-2 hover:border-ink-3"
                                        }`}
                                    >
                                        <input type="radio" name="currency" value={c} checked={currency === c} onChange={() => setCurrency(c)} className="sr-only" />
                                        <span className="block font-serif text-lg">{c}</span>
                                        <span className="block text-xs text-ink-3">{t(`currencies.${c}`)}</span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="flex items-center justify-between gap-3">
                            {skip}
                            <Button type="submit" disabled={saving}>{t("continue")}</Button>
                        </div>
                    </form>
                )}

                {step === "account" && (
                    <form onSubmit={saveAccount} className="mt-5 space-y-4">
                        {(accounts.data?.length ?? 0) > 0 && (
                            <p className="rounded-[3px] border border-rule bg-paper px-3 py-2 text-sm text-ink-2">
                                {t("steps.account.existing", { count: accounts.data?.length ?? 0 })}
                            </p>
                        )}
                        <label className={labelClass}>{t("fields.accountName")}
                            <input value={account.name} onChange={(e) => setAccount((a) => ({ ...a, name: e.target.value }))} required maxLength={60} placeholder={t("fields.accountNamePlaceholder")} className={fieldClass} />
                        </label>
                        <label className={labelClass}>{t("fields.accountType")}
                            <select value={account.type} onChange={(e) => setAccount((a) => ({ ...a, type: e.target.value as AccountType }))} className={fieldClass}>
                                {ACCOUNT_TYPES.map((ty) => <option key={ty} value={ty}>{t(`accountTypes.${ty}`)}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("fields.openingBalance", { currency })}
                            <input value={account.opening_balance} onChange={(e) => setAccount((a) => ({ ...a, opening_balance: e.target.value }))} inputMode="decimal" pattern="-?\d+([.,]\d{1,2})?" placeholder="0.00" className={`${fieldClass} figures`} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("fields.openingBalanceHint")}</span>
                        </label>
                        <div className="flex items-center justify-between gap-3">
                            {skip}
                            <Button type="submit" disabled={saving}>{t("steps.account.submit")}</Button>
                        </div>
                    </form>
                )}

                {step === "entry" && (
                    <form onSubmit={saveEntry} className="mt-5 space-y-4">
                        <div role="radiogroup" aria-label={t("fields.entryType")} className="grid grid-cols-2 rounded-[3px] border border-rule-strong p-0.5">
                            {(["expense", "income"] as const).map((ty) => (
                                <button
                                    key={ty}
                                    type="button"
                                    role="radio"
                                    aria-checked={entry.type === ty}
                                    onClick={() => setEntry((x) => ({ ...x, type: ty }))}
                                    className={`rounded-[2px] py-1.5 text-sm ${entry.type === ty ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"}`}
                                >
                                    {t(`entryTypes.${ty}`)}
                                </button>
                            ))}
                        </div>
                        <label className={labelClass}>{t("fields.amount", { currency: user?.currency ?? currency })}
                            <input value={entry.amount} onChange={(e) => setEntry((x) => ({ ...x, amount: e.target.value }))} required inputMode="decimal" pattern="\d+([.,]\d{1,2})?" placeholder="0.00" className={`${fieldClass} figures text-lg`} />
                        </label>
                        <label className={labelClass}>{t("fields.category")}
                            <select value={entry.category_id} onChange={(e) => setEntry((x) => ({ ...x, category_id: e.target.value }))} required className={fieldClass}>
                                {categoryOptions}
                            </select>
                        </label>
                        <label className={labelClass}>{t("fields.description")} <span className="font-normal text-ink-3">{t("optional")}</span>
                            <input value={entry.description} onChange={(e) => setEntry((x) => ({ ...x, description: e.target.value }))} maxLength={255} placeholder={t("fields.descriptionPlaceholder")} className={fieldClass} />
                        </label>
                        <div className="flex items-center justify-between gap-3">
                            {skip}
                            <Button type="submit" disabled={saving}>{t("steps.entry.submit")}</Button>
                        </div>
                    </form>
                )}

                {step === "budget" && (
                    <form onSubmit={saveBudget} className="mt-5 space-y-4">
                        <label className={labelClass}>{t("fields.category")}
                            <select value={budget.category_id} onChange={(e) => setBudget((b) => ({ ...b, category_id: e.target.value }))} required className={fieldClass}>
                                {categoryOptions}
                            </select>
                        </label>
                        <label className={labelClass}>{t("fields.monthlyLimit", { currency: user?.currency ?? currency })}
                            <input value={budget.amount} onChange={(e) => setBudget((b) => ({ ...b, amount: e.target.value }))} required inputMode="decimal" pattern="\d+([.,]\d{1,2})?" placeholder="0.00" className={`${fieldClass} figures`} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("fields.monthlyLimitHint")}</span>
                        </label>
                        <div className="flex items-center justify-between gap-3">
                            {skip}
                            <Button type="submit" disabled={saving}>{t("steps.budget.submit")}</Button>
                        </div>
                    </form>
                )}
            </section>

            <p className="mt-6 text-center text-sm text-ink-3">
                <Link href="/" className="underline decoration-rule-strong underline-offset-2 hover:text-ink">{t("skipAll")}</Link>
            </p>
        </div>
    );
}
