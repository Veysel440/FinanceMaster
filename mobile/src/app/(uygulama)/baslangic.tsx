import { useQuery, useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Platform, Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Budget, BudgetPeriod, Category, PageMeta, Transaction } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Field, LinkButton, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { Check } from "@/ui/icons";
import { useWrite } from "@/ui/useWrite";
import { ACCOUNT_TYPES } from "@/utils/account";
import { isoDate } from "@/utils/format";
import { nextStep, STEPS, stepsDone, type Step } from "@/utils/welcome";

const CURRENCIES = ["TRY", "USD", "EUR"] as const;
const TYPES = Object.keys(ACCOUNT_TYPES) as Account["type"][];
/** iOS'un ondalık klavyesinde eksi işareti yoktur; kart borcu eksi yazılır. */
const SIGNED_KEYBOARD = Platform.OS === "ios" ? "numbers-and-punctuation" : "numeric";

type Currency = (typeof CURRENCIES)[number];
type Data = { accounts: Account[]; categories: Category[]; month: string; hasEntry: boolean; hasBudget: boolean };

/** İlk kullanım: para birimi → hesap → ilk kayıt → bütçe. Her adım atlanabilir; ilerleme gerçek kayıtlardan okunur. */
export default function WelcomeScreen() {
    const t = useTranslations("onboarding");
    const { user } = useAuth();
    const name = user?.name.split(" ")[0] ?? "";
    // "ledger" altında: her adımdan sonra kendiliğinden yenilenir.
    const data = useQuery({
        queryKey: ["ledger", "welcome"],
        // İlk adım bu veriyle seçilir; önceki açılıştan kalan eski ilerleme kullanılmasın.
        gcTime: 0,
        queryFn: async ({ signal }): Promise<Data> => {
            const [accounts, categories, entries, budgets, period] = await Promise.all([
                getData<Account[]>("/accounts", undefined, signal),
                getData<Category[]>("/categories", undefined, signal),
                request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { signal }),
                getData<Budget[]>("/budgets", undefined, signal),
                getData<BudgetPeriod>("/budget-periods/current", undefined, signal),
            ]);
            return { accounts, categories, month: period.month, hasEntry: entries.data.length > 0, hasBudget: budgets.some((b) => b.month.startsWith(period.month)) };
        },
    });
    return (
        <FormScreen title={name === "" ? t("titleAnonymous") : t("title", { name })}>
            <Text tone="ink2">{t("intro")}</Text>
            <Loaded query={data}>{(loaded) => <Steps {...loaded} start={(user?.currency ?? "TRY") as Currency} />}</Loaded>
        </FormScreen>
    );
}

function Steps({ start, ...data }: Data & { start: Currency }) {
    const t = useTranslations("onboarding");
    const colors = useColors();
    // Burada tutulur: ayar kaydedilince kullanıcı bilgisi yenilenene kadar sonraki adım eski birimi görmesin.
    const [currency, setCurrency] = useState<Currency>(start);
    const [saved, setSaved] = useState<Step[]>([]);
    const done = stepsDone({ saved, accounts: data.accounts.length, hasEntry: data.hasEntry, hasBudget: data.hasBudget });
    const [step, setStep] = useState<Step>(() => STEPS.find((s) => !done[s]) ?? "budget");
    const advance = () => {
        const next = nextStep(step);
        if (next === null) router.back();
        else setStep(next);
    };
    const shared = { ...data, currency, advance: () => { setSaved([...saved, step]); advance(); } };

    return (
        <>
            <View accessibilityLabel={t("progressLabel")} style={{ flexDirection: "row", gap: 8 }}>
                {STEPS.map((s, i) => {
                    const current = s === step;
                    const short = t(`steps.${s}.short`);
                    return (
                        <Pressable key={s} accessibilityRole="button" accessibilityLabel={`${i + 1}. ${short}${done[s] ? ` ${t("stepDone")}` : ""}`} accessibilityState={{ selected: current }} onPress={() => setStep(s)} hitSlop={6} style={{ flex: 1, minHeight: 44, gap: 6 }}>
                            <View style={{ height: 4, borderRadius: 1, backgroundColor: current ? colors.accent : done[s] ? colors.ink : colors.ruleStrong }} />
                            <View style={{ flexDirection: "row", gap: 3 }}>
                                {done[s] && <View style={{ paddingTop: 3 }}><Check size={12} color={colors.ink} /></View>}
                                <Text size="small" tone={current ? "ink" : "ink3"} font={current ? "strong" : undefined} style={{ flexShrink: 1 }}>{done[s] ? short : `${i + 1}. ${short}`}</Text>
                            </View>
                        </Pressable>
                    );
                })}
            </View>
            <View style={{ gap: 4 }}>
                <Text size="title" font="serif" accessibilityRole="header">{t(`steps.${step}.title`)}</Text>
                <Text size="small" tone="ink2">{t(`steps.${step}.hint`)}</Text>
            </View>
            {step === "currency" && <CurrencyStep value={currency} onChange={setCurrency} advance={shared.advance} />}
            {step === "account" && <AccountStep {...shared} />}
            {step === "entry" && <EntryStep {...shared} />}
            {step === "budget" && <BudgetStep {...shared} />}
            <LinkButton label={t("skip")} onPress={advance} />
            <LinkButton tone="ink3" label={t("skipAll")} onPress={() => router.back()} />
        </>
    );
}

function CurrencyStep({ value, onChange, advance }: { value: Currency; onChange: (value: Currency) => void; advance: () => void }) {
    const t = useTranslations("onboarding");
    const client = useQueryClient();
    const { locale } = usePreferences();
    const { user } = useAuth();
    const { busy, error, save } = useWrite();
    const submit = () =>
        save({ name: "currency", send: () => request("PUT", "/settings", { body: { currency: value, locale: user?.locale ?? locale } }), done: t(`currencies.${value}`), failed: t("errors.generic") }, () => {
            // Ana birim bütün özetleri değiştirir.
            void client.invalidateQueries();
            advance();
        });
    return (
        <>
            <Select label={t("steps.currency.short")} options={CURRENCIES.map((c) => ({ value: c, label: t(`currencies.${c}`), detail: c }))} value={value} onChange={onChange} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("continue")} busy={busy !== null} onPress={() => void submit()} />
        </>
    );
}

type StepProps = Data & { currency: Currency; advance: () => void };

function AccountStep({ accounts, currency, advance }: StepProps) {
    const t = useTranslations("onboarding");
    const tDone = useTranslations("accounts.toast");
    const tMobile = useTranslations("mobile.form");
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState("");
    const [type, setType] = useState<Account["type"]>("bank");
    const [opening, setOpening] = useState("");
    const submit = () => {
        if (name.trim() === "") return setError(tMobile("titleRequired"));
        const body = { name: name.trim(), type, currency, opening_balance: normalizeAmountInput(opening) || "0" };
        void save({ name: "account", send: (idempotencyKey) => request("POST", "/accounts", { body, idempotencyKey }), done: tDone("accountCreated"), failed: t("errors.generic") }, advance);
    };
    return (
        <>
            {accounts.length > 0 && <Notice tone="accent">{t("steps.account.existing", { count: accounts.length })}</Notice>}
            <Field label={t("fields.accountName")} value={name} onChangeText={setName} placeholder={t("fields.accountNamePlaceholder")} maxLength={60} />
            <Select label={t("fields.accountType")} options={TYPES.map((value) => ({ value, label: t(`accountTypes.${value}`) }))} value={type} onChange={setType} />
            <Field label={t("fields.openingBalance", { currency })} hint={t("fields.openingBalanceHint")} value={opening} onChangeText={setOpening} keyboardType={SIGNED_KEYBOARD} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("steps.account.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function EntryStep({ accounts, categories, currency, advance }: StepProps) {
    const t = useTranslations("onboarding");
    const tDone = useTranslations("transactions.toast");
    const tMobile = useTranslations("mobile.form");
    const { busy, error, setError, save } = useWrite();
    const [type, setType] = useState<"expense" | "income">("expense");
    const [amount, setAmount] = useState("");
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const [description, setDescription] = useState("");
    // Kayıt fişindeki gibi ilk hesaba yazılır; tutar o hesabın birimindedir.
    const account = accounts[0];
    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("amountRequired"));
        if (categoryId === null) return setError(tMobile("categoryRequired"));
        const body = { type, amount: normalizeAmountInput(amount), date: isoDate(new Date()), category_id: categoryId, description: description.trim() || null, account_id: account?.id };
        void save({ name: "entry", send: (idempotencyKey) => request("POST", "/transactions", { body, idempotencyKey }), done: tDone("added"), failed: t("errors.generic") }, advance);
    };
    return (
        <>
            <Segments label={t("fields.entryType")} value={type} onChange={setType} options={(["expense", "income"] as const).map((value) => ({ value, label: t(`entryTypes.${value}`) }))} />
            <Field label={t("fields.amount", { currency: account?.currency ?? currency })} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
            <CategorySelect categories={categories} value={categoryId} onChange={setCategoryId} />
            <Field label={`${t("fields.description")} ${t("optional")}`} value={description} onChangeText={setDescription} placeholder={t("fields.descriptionPlaceholder")} maxLength={255} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("steps.entry.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function BudgetStep({ categories, month, currency, advance }: StepProps) {
    const t = useTranslations("onboarding");
    const tMobile = useTranslations("mobile.form");
    const { busy, error, setError, save } = useWrite();
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const [amount, setAmount] = useState("");
    const submit = () => {
        if (categoryId === null) return setError(tMobile("categoryRequired"));
        if (amount.trim() === "") return setError(tMobile("amountRequired"));
        const body = { category_id: categoryId, amount: normalizeAmountInput(amount), month };
        void save({ name: "budget", send: () => request("POST", "/budgets", { body }), done: t("finished"), failed: t("errors.generic") }, advance);
    };
    return (
        <>
            <CategorySelect categories={categories} value={categoryId} onChange={setCategoryId} />
            <Field label={t("fields.monthlyLimit", { currency })} hint={t("fields.monthlyLimitHint")} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("steps.budget.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function CategorySelect({ categories, value, onChange }: { categories: Category[]; value: number | null; onChange: (id: number) => void }) {
    const t = useTranslations("onboarding");
    return <Select label={t("fields.category")} placeholder={t("chooseCategory")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={value} onChange={onChange} />;
}
