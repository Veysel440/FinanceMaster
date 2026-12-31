import { useMutation, useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { ExpenseClassifications } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Amount, Button, Line, LinkButton, Loaded, Notice, Select, Sheet, Text, useErrorText } from "@/ui";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { EXPENSE_CLASSES, EXPENSE_GROUPS, type ExpenseClass } from "@/utils/expenses";

/** Kategorilerin zorunlu/isteğe bağlı ve sabit/değişken sınıfı (ADR 0058). Geçmiş tutarlar değişmez. */
export default function ExpenseClassesScreen() {
    const t = useTranslations("expenses");
    const page = useQuery({ queryKey: ["ledger", "expense-classes"], queryFn: ({ signal }) => getData<ExpenseClassifications>("/expense-classifications", { period: "last_year" }, signal) });
    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={page}>
                {(data) => (
                    <>
                        <Summary data={data} />
                        <Classes categories={data.categories} currency={data.currency} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Summary({ data }: { data: ExpenseClassifications }) {
    const t = useTranslations("expenses");
    const { date, money } = useFormat();
    const { hidden } = usePreferences();
    const { currency, period, groups } = data;
    const change = (g: (typeof groups)[string]) =>
        g.change_percent === null ? (minorOf(g.amount) > 0 ? t("isNew") : null) : g.change_percent === 0 ? t("same") : t(g.change_percent > 0 ? "up" : "down", { pct: Math.abs(g.change_percent) });
    return (
        <>
            <Text size="small" tone="ink3">{t("period", { from: date(period.from), to: date(period.to) })}</Text>
            {minorOf(data.expense) === 0 ? (
                <Text tone="ink2">{t("empty", { currency })}</Text>
            ) : (
                <Sheet>
                    {EXPENSE_GROUPS.map((key, i) => {
                        const g = groups[key];
                        // Oranlar da tutarları ele verir: gizlilik modunda yazılmaz.
                        const hint = hidden ? undefined : [g.expense_percent !== null && t("ofExpense", { pct: g.expense_percent }), g.income_percent === null ? t("noIncome") : t("ofIncome", { pct: g.income_percent }), change(g)].filter(Boolean).join(" · ");
                        return <Line key={key} last={i === EXPENSE_GROUPS.length - 1} label={t(`groups.${key}`)} hint={hint}><Amount value={g.amount} currency={currency} font="strong" /></Line>;
                    })}
                </Sheet>
            )}
            {minorOf(data.loan_principal) > 0 && <Text size="small" tone="ink2">{t("principal", { amount: money(data.loan_principal, currency) })}</Text>}
        </>
    );
}

function Classes({ categories, currency }: { categories: ExpenseClassifications["categories"]; currency: string }) {
    const t = useTranslations("expenses");
    const tError = useTranslations("mobile.error");
    const { signed } = useFormat();
    const { busy, act } = useWrite();
    // Yalnızca değiştirilenler tutulur ve gönderilir: başka yerde değişen kategori geri yazılmaz.
    const [draft, setChosen] = useState<Record<number, ExpenseClass | null>>({});
    const errorText = useErrorText();
    const preview = useMutation({ mutationFn: async () => (await request<{ data: ExpenseClassifications }>("POST", "/expense-classifications/preview", { body: body() })).data });
    // Seçim değişince eski önizleme yanlış olur: kaldırılır.
    const setDraft = (next: typeof draft) => {
        setChosen(next);
        preview.reset();
    };
    const saved = (c: (typeof categories)[number]) => c.expense_class as ExpenseClass | null;
    const chosen = (c: (typeof categories)[number]) => (c.category_id in draft ? draft[c.category_id] : saved(c));
    const changed = categories.filter((c) => chosen(c) !== saved(c));
    const fillable = categories.filter((c) => chosen(c) === null && c.suggested !== null);
    const options = [{ value: "unclassified" as const, label: t("classes.unclassified") }, ...EXPENSE_CLASSES.map((value) => ({ value, label: t(`classes.${value}`) }))];

    const body = () => ({ classes: changed.map((c) => ({ category_id: c.category_id, expense_class: chosen(c) })) });

    const save = () => {
        preview.reset();
        return act({ name: "save", send: () => request("PUT", "/expense-classifications", { body: body() }), done: t("saved"), failed: tError("failed") });
    };

    return (
        <>
            <Sheet title={t("caption")}>
                <View style={{ padding: 16, gap: 16 }}>
                    {fillable.length > 0 && <LinkButton tone="accent" label={t("pick")} onPress={() => setDraft({ ...draft, ...Object.fromEntries(fillable.map((c) => [c.category_id, c.suggested as ExpenseClass])) })} />}
                    {[...categories].sort((a, b) => minorOf(b.amount) - minorOf(a.amount)).map((c) => (
                        <View key={c.category_id} style={{ gap: 4 }}>
                            <Select label={c.category} options={options} value={chosen(c) ?? "unclassified"} onChange={(value) => setDraft({ ...draft, [c.category_id]: value === "unclassified" ? null : value })} />
                            <Text size="small" tone="ink3">
                                {[`${t("amount")}: ${signed(c.amount, currency)}`, chosen(c) === null && c.suggested !== null && t("suggestion", { class: t(`classes.${c.suggested as ExpenseClass}`) })].filter(Boolean).join(" · ")}
                            </Text>
                        </View>
                    ))}
                    <Text size="small" tone="ink3">{t("rule")}</Text>
                    {preview.isError && <Notice>{errorText(preview.error, tError("failed"))}</Notice>}
                    <Button variant="quiet" label={t("preview")} busy={preview.isPending} disabled={changed.length === 0} onPress={() => preview.mutate()} />
                    <Button label={t("save")} busy={busy !== null} disabled={changed.length === 0} onPress={() => void save()} />
                </View>
            </Sheet>
            {preview.data && (
                <View style={{ gap: 12 }}>
                    <Text size="title" font="serif" accessibilityRole="header" accessibilityLiveRegion="polite">{t("previewTitle")}</Text>
                    <Text tone="ink2">{t("previewNote")}</Text>
                    <Summary data={preview.data} />
                </View>
            )}
        </>
    );
}
