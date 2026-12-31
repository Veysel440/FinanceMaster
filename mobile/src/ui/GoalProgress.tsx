import { View } from "react-native";
import { useTranslations } from "use-intl";
import type { Goal } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Meter, Tag, Text } from "./index";

/** Hedefte biriken / hedeflenen tutar ve ilerleme çubuğu. */
export function GoalProgress({ goal }: { goal: Goal }) {
    const t = useTranslations("goals.list");
    const colors = useColors();
    const { money } = useFormat();
    const percent = Math.round(Number(goal.progress));
    const done = goal.status === "completed";
    return (
        <View style={{ gap: 6 }}>
            <View style={{ flexDirection: "row", alignItems: "baseline", justifyContent: "space-between", gap: 12 }}>
                <Text font="strong" style={{ fontVariant: ["tabular-nums"], flexShrink: 1 }}>
                    {money(goal.current_amount, goal.currency)}
                    <Text size="small" tone="ink3"> / {money(goal.target_amount, goal.currency)}</Text>
                </Text>
                {done && <Tag tone="income">{t("completedTag")}</Tag>}
            </View>
            <Meter percent={percent} label={t("progressLabel", { name: goal.title })} text={t("percent", { value: percent })} color={done ? colors.income : colors.ink} />
        </View>
    );
}

/** "Bu hızla Ekim 2026 tamamlanır. Son tarihten 2 ay sonra." Tahmin yoksa hiçbir şey yazmaz. */
export function GoalFinish({ goal: { forecast } }: { goal: Goal }) {
    const t = useTranslations("web.goals.forecast");
    const { month } = useFormat();
    if (forecast.state === "too_long") return <Text size="small" tone="danger">{t("tooLong")}</Text>;
    if (forecast.state !== "ok" || forecast.month === null) return null;
    const slack = forecast.slack ?? 0;
    return (
        <Text size="small" tone="ink2">
            {t("ok", { month: month(forecast.month) })}{" "}
            {slack === 0 ? t("onTime") : <Text size="small" tone={slack > 0 ? "income" : "danger"}>{t(slack > 0 ? "early" : "late", { count: Math.abs(slack) })}</Text>}
        </Text>
    );
}
