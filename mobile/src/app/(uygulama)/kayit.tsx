import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, CategorySuggestion, Project, RentTax, Transaction, Vehicle } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { FONTS } from "@/theme";
import { Amount, Button, Field, Line, Loaded, Notice, Segments, Select, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { FuelFields } from "@/ui/FuelFields";
import { SplitFields } from "@/ui/SplitFields";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { fuelBody, lockOf, refundable, shareBody, type FuelInput, type Share } from "@/utils/entry";
import { EXPENSE_CLASSES, type ExpenseClass } from "@/utils/expenses";
import { amountText, isoDate } from "@/utils/format";
import { FIRST_YEAR } from "@/utils/rentTax";
import { useDebounced } from "@/utils/useDebounced";

/** Listede "yok" seçeneğinin değeri. */
const NONE = 0;

type Preset = { project?: string; account?: string; type?: string; vehicle?: string };

/** Kayıt fişi: yeni gelir/gider ya da `id` verilirse var olan kaydın düzeltilmesi. `project`, `account`, `type` ve `vehicle` seçili gelir. */
export default function EntryScreen() {
    const { id, ...params } = useLocalSearchParams<Preset & { id?: string }>();
    // "Yaz ve yenisini aç" her seferinde boş bir form kurar: hesap, tür ve proje kalır, tekrar anahtarı yenilenir.
    const [{ round, preset }, setRound] = useState<{ round: number; preset: Preset }>({ round: 0, preset: params });
    const t = useTranslations("transactions");
    const tRefund = useTranslations("web.refund");
    const form = useFormData(["entry", id ?? "new"], async (signal) => {
        const [accounts, categories, projects, vehicles, entry] = await Promise.all([
            getData<Account[]>("/accounts", undefined, signal),
            getData<Category[]>("/categories", undefined, signal),
            getData<Project[]>("/projects", undefined, signal),
            getData<Vehicle[]>("/vehicles", undefined, signal),
            id ? getData<Transaction>(`/transactions/${encodeURIComponent(id)}`, undefined, signal) : null,
        ]);
        return { accounts, categories, projects, vehicles: vehicles.filter((v) => v.closed_on === null || v.id === entry?.fuel?.vehicle_id), entry };
    });

    return (
        <FormScreen title={form.data?.entry?.is_reversal ? tRefund("title") : id ? t("form.editTitle") : t("panel.title")}>
            <Loaded query={form}>{(data) => (data.entry?.is_reversal ? <Reversal entry={data.entry} /> : <EntryForm key={data.entry?.id ?? `new-${round}`} {...data} preset={preset} added={round > 0} onAnother={(next) => setRound({ round: round + 1, preset: next })} />)}</Loaded>
        </FormScreen>
    );
}

/** Silme düğmesinin işi; iki görünümde de aynıdır. */
function useRemove(entry: Transaction | null, save: ReturnType<typeof useWrite>["save"]) {
    const t = useTranslations("transactions");
    return async () => {
        if (entry === null || !(await confirm(t("toast.confirmDelete"), { yes: t("ledger.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/transactions/${entry.id}`), done: t("toast.deleted"), failed: t("toast.deleteFailed") });
    };
}

/** İade ya da iptal kaydı düzeltilmez: bağlı olduğu harcamayı izler. Yanlış yazıldıysa silinir (ADR 0071). */
function Reversal({ entry }: { entry: Transaction }) {
    const t = useTranslations("transactions");
    const tWeb = useTranslations("web");
    const { date } = useFormat();
    const { busy, error, save } = useWrite();
    const remove = useRemove(entry, save);
    return (
        <>
            <Sheet title={entry.description || entry.category || undefined}>
                <Line label={tWeb("refund.amount")}><Amount value={entry.amount} currency={entry.currency} kind="expense" font="strong" /></Line>
                <Line label={t("form.date")}><Text>{date(entry.date)}</Text></Line>
                <Line label={t("form.category")}><Text style={{ flexShrink: 1 }}>{entry.category}</Text></Line>
                <Line label={t("form.account")} last><Text style={{ flexShrink: 1 }}>{entry.account}</Text></Line>
            </Sheet>
            {error !== null && <Notice>{error}</Notice>}
            <Button variant="danger" label={t("ledger.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
        </>
    );
}

type FormProps = { accounts: Account[]; categories: Category[]; projects: Project[]; vehicles: Vehicle[]; entry: Transaction | null; preset: Preset; /** Az önce bir kayıt yazıldı, form sıradaki için açıldı. */ added: boolean; onAnother: (preset: Preset) => void };

function EntryForm({ accounts, categories, projects, vehicles, entry, preset, added, onAnother }: FormProps) {
    const t = useTranslations("transactions");
    const tMobile = useTranslations("mobile");
    const tProjects = useTranslations("projects");
    const tWeb = useTranslations("web");
    const tExpenses = useTranslations("expenses");
    const tWarranty = useTranslations("warranty");
    const { date } = useFormat();
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();

    const [type, setType] = useState<"income" | "expense">((entry?.type ?? preset.type) === "income" ? "income" : "expense");
    const [amount, setAmount] = useState(amountText(entry?.amount, locale));
    const [description, setDescription] = useState(entry?.description ?? "");
    const [day, setDay] = useState(entry?.date.slice(0, 10) ?? isoDate(new Date()));
    const [accountId, setAccountId] = useState<number | null>(entry?.account_id ?? accounts.find((a) => a.id === Number(preset.account))?.id ?? accounts[0]?.id ?? null);
    // Kullanıcının kendi seçtiği kategori; yoksa öneri kullanılır.
    const [chosen, setChosen] = useState<number | null>(entry?.category_id ?? null);
    const [projectId, setProjectId] = useState(entry === null ? Number(preset.project) || NONE : (entry.project_id ?? NONE));
    const [shares, setShares] = useState<Share[]>(() => (entry?.splits ?? []).map((s) => ({ category_id: s.category_id, amount: amountText(s.amount, locale) })));
    const [expenseClass, setExpenseClass] = useState((entry?.expense_class ?? null) as ExpenseClass | null);
    const [fuel, setFuel] = useState<FuelInput>(() => ({
        vehicle: entry === null ? (vehicles.find((v) => v.id === Number(preset.vehicle))?.id ?? 0) : (entry.fuel?.vehicle_id ?? 0),
        km: String(entry?.fuel?.km ?? ""),
        litres: amountText(entry?.fuel?.litres, locale),
        full: entry?.fuel?.full ?? true,
    }));
    const lock = entry === null ? null : lockOf(entry);

    // Taksitli alışa ve krediye yakıt bilgisi yazılmaz.
    const fuelable = type === "expense" && vehicles.length > 0 && (entry === null || (entry.installment_plan_id === null && entry.loan_id === null));

    const typed = description.trim();
    const settled = useDebounced(typed);
    const suggestion = useQuery({
        queryKey: ["suggest", type, settled],
        queryFn: ({ signal }) => getData<CategorySuggestion>("/categories/suggest", { description: settled, type }, signal),
        enabled: chosen === null && settled.length >= 3,
    });
    const suggested = chosen === null && settled === typed && settled.length >= 3 ? (suggestion.data?.category_id ?? null) : null;
    const categoryId = chosen ?? suggested;
    const currency = accounts.find((a) => a.id === accountId)?.currency ?? entry?.currency ?? user?.currency ?? "TRY";

    const submit = (another = false) => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        if (categoryId === null) return setError(tMobile("form.categoryRequired"));
        // Tutar metin olarak gider; kayan noktaya çevrilmez. Değişmeyen hesap gönderilmez: arşivlenmiş olabilir.
        const body = { type, amount: normalizeAmountInput(amount), date: day, description: typed || null, category_id: categoryId, account_id: accountId === entry?.account_id ? undefined : (accountId ?? undefined), project_id: projectId || null, expense_class: type === "expense" ? expenseClass : null, splits: shareBody(shares), ...(fuelable ? fuelBody(fuel) : {}) };
        void save(
            entry
                ? { name: "save", send: () => request("PUT", `/transactions/${entry.id}`, { body }), done: t("toast.updated"), failed: t("toast.updateFailed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/transactions", { body, idempotencyKey }), done: t("toast.added"), failed: t("toast.addFailed") },
            another ? () => onAnother({ account: String(accountId ?? ""), type, project: String(projectId || ""), vehicle: String(fuel.vehicle || "") }) : undefined,
        );
    };

    const remove = useRemove(entry, save);

    return (
        <>
            {added && <Notice tone="accent">{t("toast.added")}</Notice>}
            {entry && lock !== null ? (
                <>
                    <Notice tone="accent">{tWeb(`transactions.${lock}`)}</Notice>
                    <Sheet>
                        <Line label={t(entry.type === "income" ? "form.income" : "form.expense")}><Amount value={entry.amount} currency={entry.currency} font="strong" /></Line>
                        <Line label={t("form.date")}><Text>{date(entry.date)}</Text></Line>
                        <Line label={t("form.account")} last><Text style={{ flexShrink: 1 }}>{entry.account}</Text></Line>
                    </Sheet>
                </>
            ) : (
                <>
                    <Segments label={t("form.typeLegend")} value={type} onChange={setType} options={[{ value: "expense", label: t("form.expense") }, { value: "income", label: t("form.income") }]} />
                    <Field label={t("form.amount", { currency })} value={amount} onChangeText={setAmount} placeholder={t("form.amountPlaceholder")} keyboardType="decimal-pad" autoFocus={entry === null} style={{ fontFamily: FONTS.serif, fontSize: 28, minHeight: 60 }} />
                </>
            )}
            <Field label={`${t("form.description")} ${t("form.optional")}`} value={description} onChangeText={setDescription} placeholder={t("form.descriptionPlaceholder")} maxLength={255} />
            <View style={{ gap: 6 }}>
                <Select label={t("form.category")} placeholder={t("form.categoryPlaceholder")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setChosen} />
                {suggested !== null && <Text size="small" tone="ink3" accessibilityLiveRegion="polite">{t("form.suggested")}</Text>}
            </View>
            <SplitFields shares={shares} onChange={setShares} amount={amount} currency={currency} categories={categories} main={categoryId} />
            {lock === null && accounts.length > 1 && <Select label={t("form.account")} options={accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={accountId} onChange={setAccountId} />}
            {lock === null && <DateField label={t("form.date")} value={day} onChange={setDay} />}
            {projects.length > 0 && (
                <Select
                    label={tProjects("transaction.label")}
                    options={[{ value: NONE, label: tProjects("transaction.none") }, ...projects.map((p) => ({ value: p.id, label: p.name, detail: p.status === "finished" ? tProjects("finished") : undefined }))]}
                    value={projectId}
                    onChange={setProjectId}
                />
            )}
            {type === "expense" && (
                <View style={{ gap: 6 }}>
                    <Select
                        label={tExpenses("formSummary")}
                        options={[{ value: "", label: tExpenses("formDefault") }, ...EXPENSE_CLASSES.map((value) => ({ value, label: tExpenses(`classes.${value}`) }))]}
                        value={expenseClass ?? ""}
                        onChange={(value) => setExpenseClass(value === "" ? null : (value as ExpenseClass))}
                    />
                    <Text size="small" tone="ink3">{tExpenses("formHint")}</Text>
                </View>
            )}
            {fuelable && <FuelFields fuel={fuel} onChange={setFuel} vehicles={vehicles} projectHint={entry === null && projectId === NONE} />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : entry ? t("form.update") : t("form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={() => submit()} />
            {entry === null && <Button variant="quiet" label={tWeb("transactions.saveAndNew")} disabled={busy !== null} onPress={() => submit(true)} />}
            {entry && refundable(entry) > 0 && <Button variant="quiet" label={tWeb("refund.title")} disabled={busy !== null} onPress={() => router.replace({ pathname: "/iade", params: { id: entry.id } })} />}
            {entry?.type === "expense" && <Button variant="quiet" label={tWarranty("track")} disabled={busy !== null} onPress={() => router.replace({ pathname: "/garanti", params: { transaction: entry.id } })} />}
            {entry && <RentExpenseButton entry={entry} disabled={busy !== null} />}
            {entry && lock === null && <Button variant="danger" label={t("ledger.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}

/** TL gideri kiraya verilen evin gideri olarak yazar; o yıl için evi olmayana görünmez (ADR 0092). */
function RentExpenseButton({ entry, disabled }: { entry: Transaction; disabled: boolean }) {
    const t = useTranslations("rentTax.expenses");
    const year = Number(entry.date.slice(0, 4));
    const report = useQuery({ queryKey: ["ledger", "rent-tax", year], queryFn: ({ signal }) => getData<RentTax>("/rent-tax", { year }, signal), enabled: entry.type === "expense" && entry.currency === "TRY" && year >= FIRST_YEAR });
    if (!report.data?.homes.length) return null;
    return <Button variant="quiet" label={t("track")} disabled={disabled} onPress={() => router.replace({ pathname: "/kira-gideri", params: { year, transaction: entry.id } })} />;
}
