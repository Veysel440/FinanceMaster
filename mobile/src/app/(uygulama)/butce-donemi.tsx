import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { BudgetPeriod, PeriodSuggestion, Settings } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, LinkButton, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { MonthNav } from "@/ui/MonthNav";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { PERIOD_SHIFTS } from "@/utils/budgetPeriod";

type Start = { settings: Settings; current: BudgetPeriod; suggestion: PeriodSuggestion };
type Rule = Pick<Settings, "budget_start_day" | "budget_start_shift">;

/** Bütçe döneminin hangi gün başladığı (ADR 0039): genel kural ve içinde bulunulan dönemin elle başlangıcı. */
export default function BudgetPeriodScreen() {
    const t = useTranslations("budgetRules.period");
    const form = useFormData<Start>(["budget-period"], async (signal) => {
        const [settings, current, suggestion] = await Promise.all([
            getData<Settings>("/settings", undefined, signal),
            getData<BudgetPeriod>("/budget-periods/current", undefined, signal),
            getData<PeriodSuggestion>("/budget-periods/suggestion", undefined, signal),
        ]);
        return { settings, current, suggestion };
    });
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(data) => <PeriodForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function PeriodForm({ settings, current, suggestion }: Start) {
    const t = useTranslations("budgetRules.period");
    const tError = useTranslations("mobile.error");
    const { busy, error, save } = useWrite();
    const [day, setDay] = useState(settings.budget_start_day);
    const [shift, setShift] = useState(settings.budget_start_shift);
    const dayName = (d: number) => (d === 1 ? t("first") : d === 31 ? t("last") : t("nth", { day: d }));

    const send = (name: string, rule: Rule) =>
        save({ name, send: () => request("PUT", "/settings", { body: { currency: settings.currency, locale: settings.locale, ...rule } }), done: t("saved"), failed: tError("failed") });

    return (
        <>
            <Text tone="ink2">{t("note")}</Text>
            {suggestion !== null && (
                <>
                    <Notice tone="accent">
                        {t("suggest", { payments: suggestion.payments, rule: suggestion.shift === "none" ? dayName(suggestion.day) : `${dayName(suggestion.day)}, ${t("shift")}: ${t(`shifts.${suggestion.shift}`)}` })}
                    </Notice>
                    <Button variant="quiet" label={t("apply")} busy={busy === "apply"} disabled={busy !== null} onPress={() => void send("apply", { budget_start_day: suggestion.day, budget_start_shift: suggestion.shift })} />
                </>
            )}
            <Select label={t("day")} options={Array.from({ length: 31 }, (_, i) => ({ value: i + 1, label: dayName(i + 1) }))} value={day} onChange={setDay} />
            <View style={{ gap: 6 }}>
                <Select label={t("shift")} options={PERIOD_SHIFTS.map((value) => ({ value, label: t(`shifts.${value}`) }))} value={shift} onChange={setShift} />
                <Text size="small" tone="ink3">{t("shiftHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy === "save"} disabled={busy !== null} onPress={() => void send("save", { budget_start_day: day, budget_start_shift: shift })} />
            {current.move_range !== null && <MoveMonth current={current} />}
        </>
    );
}

/** Taşınacak dönem; içinde bulunulan dönemle açılır, başka aya geçilebilir. */
function MoveMonth({ current }: { current: BudgetPeriod }) {
    const t = useTranslations("budgetRules.period");
    const { month: monthName } = useFormat();
    const [month, setMonth] = useState(current.month);
    const period = useFormData<BudgetPeriod>(["budget-period", month], (signal) => getData<BudgetPeriod>(`/budget-periods/${month}`, undefined, signal));
    return (
        <>
            <Text size="title" font="serif" accessibilityRole="header" style={{ marginTop: 12 }}>{t("moveTitle", { month: monthName(month) })}</Text>
            <MonthNav month={month} onChange={setMonth} />
            <Loaded query={period}>{(data) => data.move_range && <Move key={data.month} period={data} range={data.move_range} />}</Loaded>
        </>
    );
}

/** Maaş bu ay erken ya da geç yattıysa yalnızca bu dönemin başlangıcı değişir. */
function Move({ period, range }: { period: BudgetPeriod; range: NonNullable<BudgetPeriod["move_range"]> }) {
    const t = useTranslations("budgetRules.period");
    const tError = useTranslations("mobile.error");
    const { date } = useFormat();
    const { busy, error, save } = useWrite();
    const [start, setStart] = useState(period.start);
    const send = (name: string, starts_on: string | null) => save({ name, send: () => request("PUT", `/budget-periods/${period.month}`, { body: { starts_on } }), done: t("moved"), failed: tError("failed") });
    return (
        <>
            <View style={{ gap: 6 }}>
                <DateField label={t("startsOn")} value={start} onChange={setStart} min={range.from} max={range.to} />
                <Text size="small" tone="ink3">{t("moveHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button variant="quiet" label={t("move")} busy={busy === "move"} disabled={busy !== null || start === period.start} onPress={() => void send("move", start)} />
            {period.is_moved && <LinkButton label={t("reset", { date: date(period.rule_start) })} onPress={() => busy === null && void send("reset", null)} />}
        </>
    );
}
