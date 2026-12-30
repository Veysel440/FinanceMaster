import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import React, { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { autosavePayload, type Autosave } from "@shared/utils/autosave.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Goal, GoalAutosaveRun, GoalContribution } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, IconButton, Line, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { GoalFinish, GoalProgress } from "@/ui/GoalProgress";
import { Pencil, Trash2, Undo2 } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";

/** İlk açılışta gösterilen otomatik birikim ayı. */
const SHOWN = 6;

export default function GoalScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("goals");
    const colors = useColors();
    const path = `/goals/${encodeURIComponent(id)}`;
    const detail = useQuery({
        queryKey: ["ledger", "goals", id],
        queryFn: async ({ signal }) => {
            const [goal, contributions, runs] = await Promise.all([getData<Goal>(path, undefined, signal), getData<GoalContribution[]>(`${path}/contributions`, undefined, signal), getData<GoalAutosaveRun[]>(`${path}/autosave/runs`, undefined, signal)]);
            return { goal, contributions, runs };
        },
    });
    const goal = detail.data?.goal;

    return (
        <Page
            back
            title={goal?.title ?? t("header.title")}
            onRefresh={detail.refetch}
            action={
                goal && !goal.archived ? (
                    <IconButton label={t("list.editSr", { name: goal.title })} onPress={() => router.push({ pathname: "/hedef-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                ) : undefined
            }
        >
            <Loaded query={detail}>
                {(data) => (
                    <>
                        <GoalProgress goal={data.goal} />
                        {data.goal.archived ? <Archived goal={data.goal} /> : <Active goal={data.goal} />}
                        <History goal={data.goal} contributions={data.contributions} />
                        <Runs runs={data.runs} currency={data.goal.currency} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Archived({ goal }: { goal: Goal }) {
    const t = useTranslations("goals");
    const { busy, act } = useWrite();
    return (
        <>
            <Text tone="ink2">{t("archived.note")}</Text>
            <Button
                variant="quiet"
                label={t("archived.restore")}
                busy={busy !== null}
                onPress={() => void act({ name: "restore", send: () => request("POST", `/goals/${goal.id}/restore`), done: t("toast.restored", { name: goal.title }), failed: t("toast.restoreFailed") })}
            />
        </>
    );
}

function Active({ goal }: { goal: Goal }) {
    const t = useTranslations("goals.list");
    const { date, money } = useFormat();
    const amount = (value: string) => money(value, goal.currency);
    const strong = (c: React.ReactNode) => <Text font="strong">{c}</Text>;
    const done = goal.status === "completed";
    const pace = { recent: amount(goal.recent_monthly), needed: amount(goal.monthly_needed) };

    return (
        <>
            <View style={{ gap: 6 }}>
                <Text tone="ink2" style={{ lineHeight: 23 }}>
                    {done
                        ? t("reached", { date: date(goal.end_date) })
                        : t.rich("remaining", { left: amount(goal.remaining), date: date(goal.end_date), monthly: amount(goal.monthly_needed), ink: (c) => <Text>{c}</Text>, b: strong })}
                </Text>
                {!done && (
                    <Text tone={goal.on_track ? "income" : "ink2"} style={{ lineHeight: 23 }}>
                        {minorOf(goal.recent_monthly) <= 0 ? t("pace.none", pace) : t.rich(goal.on_track ? "pace.onTrack" : "pace.behind", { ...pace, b: strong })}
                    </Text>
                )}
                <GoalFinish goal={goal} />
            </View>
            {goal.autosave && <AutosaveSummary goal={goal} plan={goal.autosave} />}
            <View style={{ gap: 10 }}>
                <Button label={t("addContribution")} onPress={() => router.push({ pathname: "/katki", params: { goal: goal.id } })} />
                {(!done || goal.autosave) && <Button variant="quiet" label={goal.autosave ? t("editAutosave") : t("autosave")} onPress={() => router.push({ pathname: "/birikim", params: { goal: goal.id } })} />}
            </View>
        </>
    );
}

/** Otomatik birikim planının özeti ve duraklat/sürdür düğmesi. */
function AutosaveSummary({ goal, plan }: { goal: Goal; plan: Autosave }) {
    const t = useTranslations("goals.autosave");
    const colors = useColors();
    const { date, money, percent } = useFormat();
    const { busy, act } = useWrite();
    const what = plan.mode === "fixed" ? money(plan.amount ?? 0, goal.currency) : t("percentOfIncome", { value: percent(plan.percent ?? "0") });
    const finished = plan.paused && plan.last_status === "completed";
    const toggle = () =>
        act({
            name: "toggle",
            send: () => request("PUT", `/goals/${goal.id}/autosave`, { body: autosavePayload(plan, !plan.paused) }),
            done: plan.paused ? t("resumed") : t("pausedToast"),
            failed: t("failed"),
        });

    return (
        <View style={{ gap: 8, padding: 14, borderRadius: 4, backgroundColor: colors.paper2 }}>
            <Text tone="ink2" style={{ lineHeight: 23 }}>
                {t.rich("summary", { what, day: plan.day, b: (c) => <Text font="strong">{c}</Text> })}
                {plan.moves_money && ` · ${t("moves")}`}
            </Text>
            {plan.needs_accounts ? (
                <>
                    <Tag tone="danger">{t("status.account")}</Tag>
                    <Text size="small" tone="danger">{t("status.needsAccounts")}</Text>
                </>
            ) : plan.paused ? (
                <Tag tone={finished ? "income" : plan.last_status === "account_unavailable" ? "danger" : "ink2"}>{finished ? t("status.completed") : plan.last_status === "account_unavailable" ? t("status.account") : t("status.paused")}</Tag>
            ) : (
                <Text size="small" tone="ink3">{t("next", { date: date(plan.next_run_on) })}</Text>
            )}
            {!plan.needs_accounts && !plan.paused && plan.last_status === "insufficient" && <Text size="small" tone="danger">{t("status.insufficient")}</Text>}
            {!plan.needs_accounts && !finished && <LinkButton label={plan.paused ? t("resume") : t("pause")} onPress={() => busy === null && void toggle()} />}
        </View>
    );
}

/** Otomatik birikimin ay ay sonucu: ayrıldı, bakiye yetmedi, geri alındı… */
function Runs({ runs, currency }: { runs: GoalAutosaveRun[]; currency: string }) {
    const t = useTranslations("web.goals");
    const tNav = useTranslations("mobile.nav");
    const { money, month } = useFormat();
    const [all, setAll] = useState(false);
    if (runs.length === 0) return null;
    const shown = all ? runs : runs.slice(0, SHOWN);
    return (
        <Sheet title={t("runsTitle")}>
            {shown.map((run, i) => (
                <Line key={run.id} label={month(run.period)} hint={t(`runStatus.${run.reversed_at === null ? run.status : "reversed"}`)} last={i === runs.length - 1}>
                    {run.amount_minor > 0 && <Text tone={run.reversed_at === null ? "ink" : "ink3"} style={run.reversed_at !== null && { textDecorationLine: "line-through" }}>{money(fromMinor(run.amount_minor), currency)}</Text>}
                </Line>
            ))}
            {runs.length > shown.length && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tNav("older")} onPress={() => setAll(true)} /></View>}
        </Sheet>
    );
}

/** Katkı geçmişi. Otomatik birikimin katkısı silinmez: ayı geri alınır, transferi de birlikte gider (ADR 0032). */
function History({ goal, contributions }: { goal: Goal; contributions: GoalContribution[] }) {
    const t = useTranslations("goals.contribution");
    const tList = useTranslations("goals.list");
    const colors = useColors();
    const { date, money } = useFormat();
    const { busy, act } = useWrite();

    const remove = async (item: GoalContribution) => {
        const run = item.autosave_run_id;
        if (!(await confirm(t(run === null ? "deleteConfirm" : "reverseConfirm"), { yes: t(run === null ? "delete" : "reverse"), no: t("cancel") }))) return;
        await act(
            run === null
                ? { name: `delete-${item.id}`, send: () => request("DELETE", `/goals/${goal.id}/contributions/${item.id}`), done: t("deleted"), failed: t("deleteFailed") }
                : { name: `reverse-${run}`, send: (idempotencyKey) => request("POST", `/goals/${goal.id}/autosave/runs/${run}/reverse`, { idempotencyKey }), done: t("reversed"), failed: t("reverseFailed") },
        );
    };

    return (
        <Sheet title={tList("history")}>
            {contributions.length === 0 && <Empty title={t("empty")} />}
            {contributions.map((item) => {
                const out = minorOf(item.amount) < 0;
                return (
                    <View key={item.id} style={{ minHeight: 56, paddingLeft: 16, paddingRight: goal.archived ? 16 : 4, flexDirection: "row", alignItems: "center", gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                        <View style={{ flex: 1, gap: 2, paddingVertical: 8 }}>
                            <Text numberOfLines={2}>{item.is_opening ? t("opening") : (item.note ?? "—")}</Text>
                            <Text size="small" tone="ink3">{date(item.date)}</Text>
                        </View>
                        <Text font="strong" tone={out ? "danger" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{out ? "−" : "+"}{money(item.amount, item.currency)}</Text>
                        {!goal.archived && (
                            <IconButton label={item.autosave_run_id === null ? t("delete") : t("reverse")} onPress={() => busy === null && void remove(item)}>
                                {item.autosave_run_id === null ? <Trash2 size={18} color={colors.ink3} /> : <Undo2 size={18} color={colors.ink3} />}
                            </IconButton>
                        )}
                    </View>
                );
            })}
        </Sheet>
    );
}
