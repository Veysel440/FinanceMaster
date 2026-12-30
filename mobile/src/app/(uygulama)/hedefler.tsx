import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Pressable } from "react-native";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { Goal } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Loaded, Sheet, Text } from "@/ui";
import { GoalFinish, GoalProgress } from "@/ui/GoalProgress";
import { Page } from "@/ui/Page";

export default function Goals() {
    const t = useTranslations("goals");
    const goals = useQuery({ queryKey: ["ledger", "goals"], queryFn: ({ signal }) => getData<Goal[]>("/goals", { archived: 1 }, signal) });

    return (
        <Page back title={t("header.title")} onRefresh={goals.refetch}>
            <Button label={t("form.titleNew")} onPress={() => router.push("/hedef-duzenle")} />
            <Loaded query={goals}>
                {(data) => {
                    const active = data.filter((g) => !g.archived);
                    const archived = data.filter((g) => g.archived);
                    return (
                        <>
                            <Sheet>
                                {active.length === 0 && <Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} />}
                                {active.map((goal) => <Row key={goal.id} goal={goal} />)}
                            </Sheet>
                            {archived.length > 0 && <Sheet title={t("archived.title")}>{archived.map((goal) => <Row key={goal.id} goal={goal} />)}</Sheet>}
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function Row({ goal }: { goal: Goal }) {
    const t = useTranslations("goals.list");
    const colors = useColors();
    const { date, money } = useFormat();
    return (
        <Pressable
            accessibilityRole="button"
            onPress={() => router.push({ pathname: "/hedef", params: { id: goal.id } })}
            style={({ pressed }) => ({ paddingHorizontal: 16, paddingVertical: 14, gap: 8, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <Text font="serif" size="title">{goal.title}</Text>
            <GoalProgress goal={goal} />
            {!goal.archived && (
                <Text size="small" tone="ink2">
                    {goal.status === "completed"
                        ? t("reached", { date: date(goal.end_date) })
                        : t.rich("remaining", {
                              left: money(goal.remaining, goal.currency),
                              date: date(goal.end_date),
                              monthly: money(goal.monthly_needed, goal.currency),
                              ink: (c) => <Text size="small">{c}</Text>,
                              b: (c) => <Text size="small" font="strong">{c}</Text>,
                          })}
                </Text>
            )}
            {!goal.archived && <GoalFinish goal={goal} />}
        </Pressable>
    );
}
