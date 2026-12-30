import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import React from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { RecurringOutlook, RecurringPending, RecurringRule, RecurringSuggestion } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, Line, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

export default function Recurring() {
    const t = useTranslations("recurring");
    const page = useQuery({
        queryKey: ["ledger", "recurring"],
        queryFn: async ({ signal }) => {
            const [rules, pending, suggestions] = await Promise.all([
                request<{ data: RecurringRule[]; meta: { outlook: RecurringOutlook[] } }>("GET", "/recurring-rules", { signal }),
                getData<RecurringPending[]>("/recurring-rules/pending", undefined, signal),
                getData<RecurringSuggestion[]>("/recurring-rules/suggestions", undefined, signal),
            ]);
            return { rules: rules.data, outlook: rules.meta.outlook, pending, suggestions };
        },
    });

    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Button label={t("form.createTitle")} onPress={() => router.push("/kural")} />
            <Loaded query={page}>
                {({ rules, outlook, pending, suggestions }) => (
                    <>
                        {pending.length > 0 && <Bills pending={pending} />}
                        {outlook.map((o) => <Outlook key={o.currency} outlook={o} />)}
                        {suggestions.length > 0 && <Suggestions suggestions={suggestions} />}
                        <Sheet title={t("list.title")}>
                            {rules.length === 0 && <Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} />}
                            {rules.map((rule) => <Rule key={rule.id} rule={rule} />)}
                        </Sheet>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

/** Dokununca form açan satır. */
function Row({ onPress, children }: { onPress: () => void; children: React.ReactNode }) {
    const colors = useColors();
    return (
        <Pressable
            accessibilityRole="button"
            onPress={onPress}
            style={({ pressed }) => ({ minHeight: 60, paddingHorizontal: 16, paddingVertical: 10, flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            {children}
        </Pressable>
    );
}

/** Günü gelmiş ama tutarı bilinmeyen faturalar (ADR 0054). */
function Bills({ pending }: { pending: RecurringPending[] }) {
    const t = useTranslations("mobile.bills");
    const { date, money } = useFormat();
    return (
        <Sheet title={t("title")}>
            <Text size="small" tone="ink2" style={{ paddingHorizontal: 16, paddingTop: 10 }}>{t("hint")}</Text>
            {pending.map(({ recurring_rule_id: rule, due_on: due, rule: r }) => (
                <Row key={`${rule}-${due}`} onPress={() => router.push({ pathname: "/fatura", params: { rule, due } })}>
                    <View style={{ flex: 1, gap: 2 }}>
                        <Text numberOfLines={1}>{r.description || r.category}</Text>
                        <Text size="small" tone="ink3">{date(due)}</Text>
                    </View>
                    <Text size="small" tone="ink2">{t("estimate", { amount: money(r.amount, r.currency) })}</Text>
                </Row>
            ))}
        </Sheet>
    );
}

/** Bu ay kalan ve gelecek ay yazılacak tekrarlar, para birimi başına ayrı. */
function Outlook({ outlook: { currency, monthly, ...months } }: { outlook: RecurringOutlook }) {
    const t = useTranslations("web.recurring");
    const tList = useTranslations("recurring.list");
    const { money } = useFormat();
    const load = [tList("monthlyLoad", { amount: money(monthly.expense, currency) }), minorOf(monthly.income) > 0 && t("monthlyIncome", { amount: money(monthly.income, currency) })];
    return (
        <Sheet title={t("outlookTitle")} aside={<Text size="small" tone="ink3">{currency}</Text>}>
            {([["thisMonth", months.this_month], ["nextMonth", months.next_month]] as const).map(([key, sum]) => (
                <Line key={key} label={t(key)} hint={t("outlookCount", { count: sum.count })}>
                    <View style={{ alignItems: "flex-end", gap: 2 }}>
                        <Amount value={sum.expense} currency={currency} kind={minorOf(sum.expense) > 0 ? "expense" : undefined} font="strong" />
                        {minorOf(sum.income) > 0 && <Amount value={sum.income} currency={currency} kind="income" />}
                    </View>
                </Line>
            ))}
            <Text size="small" tone="ink2" style={{ paddingHorizontal: 16, paddingVertical: 12 }}>{load.filter(Boolean).join(" · ")}</Text>
        </Sheet>
    );
}

function Suggestions({ suggestions }: { suggestions: RecurringSuggestion[] }) {
    const t = useTranslations("recurring.suggestions");
    const colors = useColors();
    const { date } = useFormat();
    const { busy, act } = useWrite();

    // Tutar, hesap ve ilk tarih sunucuda kayıtlardan hesaplanır (ADR 0027).
    const accept = (s: RecurringSuggestion) =>
        act({
            name: `accept-${s.key}`,
            send: (idempotencyKey) => request<{ data: RecurringRule }>("POST", `/recurring-rules/suggestions/${s.key}/accept`, { body: {}, idempotencyKey }),
            done: ({ data }) => t("accepted", { name: data.description ?? s.description, date: date(data.start_date) }),
            failed: t("acceptFailed"),
        });
    const dismiss = (s: RecurringSuggestion) => act({ name: `dismiss-${s.key}`, send: () => request("POST", `/recurring-rules/suggestions/${s.key}/dismiss`), done: t("dismissed"), failed: t("dismissFailed") });

    return (
        <Sheet title={t("title")}>
            <Text size="small" tone="ink2" style={{ paddingHorizontal: 16, paddingTop: 10 }}>{t("hint")}</Text>
            {suggestions.map((s) => (
                <View key={s.key} style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                        <Text font="strong" style={{ flex: 1 }}>{s.description}</Text>
                        <Text>
                            {s.amount_varies && <Text size="small" tone="ink3">{t("approx")} </Text>}
                            <Amount value={s.amount} currency={s.currency} kind={s.type} font="strong" />
                        </Text>
                    </View>
                    <Text size="small" tone="ink3">{[t(`every.${s.frequency}`), s.category, s.account, t("meta", { count: s.occurrences, date: date(s.last_date) })].join(" · ")}</Text>
                    <View style={{ flexDirection: "row", flexWrap: "wrap", alignItems: "center", gap: 14 }}>
                        <Button label={t("accept")} busy={busy === `accept-${s.key}`} disabled={busy !== null} onPress={() => void accept(s)} style={{ minHeight: 44 }} />
                        <LinkButton label={t("create")} onPress={() => router.push({ pathname: "/kural", params: { suggestion: s.key } })} />
                        <LinkButton label={t("dismiss")} onPress={() => busy === null && void dismiss(s)} />
                    </View>
                </View>
            ))}
        </Sheet>
    );
}

function Rule({ rule }: { rule: RecurringRule }) {
    const t = useTranslations("recurring");
    const tCancel = useTranslations("cancelBy");
    const { date } = useFormat();
    const cancel = rule.cancel_by !== null && rule.cancel_by >= isoDate(new Date()) && tCancel("line", { date: date(rule.cancel_by) });
    return (
        <Row onPress={() => router.push({ pathname: "/kural", params: { id: rule.id } })}>
            <View style={{ flex: 1, gap: 3 }}>
                <Text numberOfLines={1}>{rule.description || rule.category}</Text>
                {rule.paused ? (
                    <Tag>{t("list.paused")}</Tag>
                ) : rule.next_run_on === null ? (
                    <Tag>{t("list.finished")}</Tag>
                ) : (
                    <Text size="small" tone="ink2">{t("list.next", { date: date(rule.next_run_on) })}</Text>
                )}
                <Text size="small" tone="ink3">{[t(`frequency.${rule.frequency}`, { interval: rule.interval }), rule.category, rule.account, cancel, t("list.count", { count: rule.occurrence_count })].filter(Boolean).join(" · ")}</Text>
            </View>
            <Amount value={rule.amount} currency={rule.currency} kind={rule.type} font="strong" />
        </Row>
    );
}
