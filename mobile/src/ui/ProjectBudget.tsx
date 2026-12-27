import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import type { Project } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Meter, Text } from "./index";

/** Tür ve günler: "Belirli süreli · 3 Ara 2026 – 10 Ara 2026". */
export function useProjectDates() {
    const t = useTranslations("projects");
    const { date } = useFormat();
    return ({ kind, starts_on, ends_on }: Project) => {
        const start = starts_on && date(starts_on);
        const end = ends_on && date(ends_on);
        const dates = start && end ? t("dates.both", { start, end }) : start ? t("dates.from", { start }) : end ? t("dates.until", { end }) : null;
        return [t(`kinds.${kind}`), dates].filter(Boolean).join(" · ");
    };
}

/** Harcanan / bütçe ve doluluk çubuğu (ADR 0068). Bütçesi ya da güncel dönemi olmayan projede çizilmez. */
export function ProjectBudget({ project }: { project: Project }) {
    const t = useTranslations("projects.budget");
    const colors = useColors();
    const { money, signed } = useFormat();
    const { budget, budget_status: status } = project;
    if (budget === null || status === null) return null;

    const over = minorOf(status.remaining) < 0;
    const left = t(over ? "over" : "left", { amount: money(fromMinor(Math.abs(minorOf(status.remaining))), budget.currency) });
    return (
        <View style={{ gap: 4 }}>
            <Text style={{ fontVariant: ["tabular-nums"] }}>
                <Text font="strong">{signed(status.spent, budget.currency)}</Text>
                <Text size="small" tone="ink3"> / {money(budget.amount, budget.currency)} · {t(status.period === "month" ? "thisMonth" : "total")}</Text>
            </Text>
            <Meter percent={status.percent} label={t("progress", { name: project.name })} text={left} color={over ? colors.danger : colors.accent} />
            <Text size="small" tone={over ? "danger" : "ink2"}>{left}</Text>
        </View>
    );
}
