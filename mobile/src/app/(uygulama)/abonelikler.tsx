import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import React, { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { RecurringPending, RecurringRule, Subscription, SubscriptionSummary } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, Line, LinkButton, LinkRow, Loaded, Meter, Sheet, Tag, Text } from "@/ui";
import { DatedRow } from "@/ui/DatedRow";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

type Data = { items: Subscription[]; summary: SubscriptionSummary; waiting: number };

const nameOf = (rule: RecurringRule | undefined) => rule?.description || rule?.category || "—";

/** Süren giderlerin yükü, yenilemeler, zamlar ve iptaller (ADR 0055, 0063). Sağlayıcıda işlem yapmaz. */
export default function SubscriptionsScreen() {
    const t = useTranslations("subscriptions");
    const page = useQuery({
        queryKey: ["ledger", "subscriptions"],
        queryFn: async ({ signal }): Promise<Data> => {
            const [items, summary, pending] = await Promise.all([
                getData<Subscription[]>("/subscriptions", undefined, signal),
                getData<SubscriptionSummary>("/subscriptions/summary", undefined, signal),
                getData<RecurringPending[]>("/recurring-rules/pending", undefined, signal),
            ]);
            return { items, summary, waiting: pending.length };
        },
    });
    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("manage")} onPress={() => router.push("/duzenli")} />
            <Loaded query={page}>{(data) => <Center {...data} />}</Loaded>
        </Page>
    );
}

function Center({ items, summary, waiting }: Data) {
    const t = useTranslations("subscriptions");
    const tWeb = useTranslations("web.recurring");
    const tRecurring = useTranslations("recurring.suggestions");
    const { date, money } = useFormat();
    const today = isoDate(new Date());
    const rules = new Map(items.map(({ rule }) => [rule.id, rule]));
    const waitingLink = waiting > 0 && <LinkButton tone="accent" label={tWeb("waiting", { count: waiting })} onPress={() => router.push("/duzenli")} />;
    if (items.length === 0) return <>{waitingLink}<Sheet><Empty title={t("emptyTitle")} hint={t("emptyHint")} /></Sheet></>;

    const trials = summary.details.filter((d) => !d.paused && d.trial_ends_on !== null && d.trial_ends_on >= today && rules.has(d.rule_id)).sort((a, b) => (a.trial_ends_on! < b.trial_ends_on! ? -1 : 1));
    const cancelling = items.map((i) => i.rule).filter((r) => !r.paused && r.cancel_by !== null && r.cancel_by >= today).sort((a, b) => (a.cancel_by! < b.cancel_by! ? -1 : 1));
    const raised = items.filter((i) => i.raised !== null);
    const cancelled = new Set(summary.cancelled.map((c) => c.rule_id));

    return (
        <>
            {waitingLink}
            {summary.totals.filter((total) => total.count > 0).map((total) => <Totals key={total.currency} total={total} named={summary.totals.length > 1} />)}
            {summary.matches.length > 0 && (
                <Section title={t("match.title")} hint={t("match.hint")}>
                    {summary.matches.map((m) => {
                        const name = nameOf(rules.get(m.rule_id));
                        return (
                            <Act key={`${m.rule_id}-${m.transaction_id}`} label={t("match.link")} name={name} done={t("match.linked", { name })} send={() => request("POST", `/subscriptions/${m.rule_id}/link`, { body: { due_on: m.due_on, transaction_id: m.transaction_id } })}>
                                <Text>{t("match.line", { date: date(m.date), amount: money(m.amount, m.currency), due: date(m.due_on), name })}</Text>
                            </Act>
                        );
                    })}
                </Section>
            )}
            {trials.length > 0 && (
                <Section title={t("trials.title")}>
                    {trials.map((d) => {
                        const rule = rules.get(d.rule_id)!;
                        return (
                            <Item key={d.rule_id} title={nameOf(rule)}>
                                <Text size="small" tone="ink2">{t("trials.line", { date: date(d.trial_ends_on!), amount: money(rule.amount, rule.currency) })}</Text>
                                {rule.cancel_by === null && <LinkButton label={t("trials.hint")} onPress={() => router.push({ pathname: "/kural", params: { id: rule.id } })} />}
                            </Item>
                        );
                    })}
                </Section>
            )}
            {cancelling.length > 0 && (
                <Section title={t("cancel.title")} hint={t("cancel.hint")}>
                    {cancelling.map((rule) => <Cancelling key={rule.id} rule={rule} />)}
                </Section>
            )}
            {raised.length > 0 && (
                <Section title={t("raised.title")}>
                    {raised.map(({ rule, raised: r }) => (
                        <Act key={rule.id} title label={t("raised.apply")} name={nameOf(rule)} done={t("raised.applied", { name: nameOf(rule) })} send={() => request("PUT", `/recurring-rules/${rule.id}`, { body: { amount: r!.amount } })}>
                            <Text size="small" tone="ink2">{t("raised.line", { old: money(rule.amount, rule.currency), new: money(r!.amount, rule.currency), date: date(r!.date) })}</Text>
                            <Text size="small" tone="danger">{t("raised.extra", { amount: money(r!.yearly_extra, rule.currency) })}</Text>
                        </Act>
                    ))}
                </Section>
            )}
            {summary.renewals.length > 0 && (
                <Section title={t("renewals.title")}>
                    {summary.renewals.map((r) => <DatedRow key={`${r.rule_id}-${r.date}`} date={r.date} title={nameOf(rules.get(r.rule_id))} notes={r.estimated ? [tRecurring("approx")] : []} amount={r.amount} currency={r.currency} type="expense" />)}
                </Section>
            )}
            <Section title={t("list")}>
                {items.map((item) => <Row key={item.rule.id} item={item} usage={summary.details.find((d) => d.rule_id === item.rule.id)?.usage ?? null} cancelled={cancelled.has(item.rule.id)} />)}
            </Section>
            {summary.cancelled.length > 0 && (
                <Section title={t("cancelled.title")}>
                    {summary.cancelled.map((c) => {
                        const name = nameOf(rules.get(c.rule_id));
                        return (
                            <Act key={c.rule_id} title label={t("cancelled.restart")} name={name} done={t("cancelled.restarted", { name })} send={() => request("POST", `/subscriptions/${c.rule_id}/restart`)}>
                                <Text size="small" tone="ink2">{t("cancelled.on", { date: date(c.cancelled_on) })}</Text>
                                <Text size="small" tone="ink2">{t("cancelled.realised", { amount: money(c.realised_saving, c.currency) })}</Text>
                                <Text size="small" tone="ink2">{t("cancelled.expected", { amount: money(c.expected_yearly, c.currency) })}</Text>
                                {c.later_charges.map((x) => <Text key={x.transaction_id} size="small" tone="danger">{t("cancelled.charge", { date: date(x.date), amount: money(x.amount, c.currency) })}</Text>)}
                            </Act>
                        );
                    })}
                </Section>
            )}
            <Text size="small" tone="ink3">{t("noProvider")}</Text>
        </>
    );
}

function Totals({ total, named }: { total: SubscriptionSummary["totals"][number]; named: boolean }) {
    const t = useTranslations("subscriptions");
    const colors = useColors();
    const { money } = useFormat();
    const { hidden } = usePreferences();
    const [open, setOpen] = useState(false);
    const { currency } = total;
    return (
        <Sheet title={named ? currency : undefined}>
            <Line label={t("total.monthly")}><Amount value={total.monthly} currency={currency} font="strong" /></Line>
            <Line label={t("total.yearly")}><Amount value={total.yearly} currency={currency} font="strong" /></Line>
            <Line last label={t("share.title")} hint={t(total.income_percent === null ? "share.unknown" : "share.hint")}>
                <Text font="strong">{total.income_percent === null ? "—" : hidden ? "•••" : t("share.value", { percent: total.income_percent })}</Text>
            </Line>
            {minorOf(total.unused_yearly) > 0 && <Text size="small" tone="ink2" style={{ paddingHorizontal: 16, paddingBottom: 12 }}>{t("unused", { amount: money(total.unused_yearly, currency) })}</Text>}
            {total.categories.length > 1 && (
                <View style={{ paddingHorizontal: 16, borderTopWidth: 1, borderColor: colors.rule }}>
                    <LinkButton label={t("categories")} expanded={open} onPress={() => setOpen(!open)} />
                    {open && (
                        <View style={{ gap: 10, paddingBottom: 14 }}>
                            {total.categories.map((c) => (
                                <View key={c.name}>
                                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                                        <Text size="small" style={{ flexShrink: 1 }}>{c.name}</Text>
                                        <Text size="small" tone="ink2">{money(c.yearly, currency)}{!hidden && ` · ${t("share.value", { percent: c.percent })}`}</Text>
                                    </View>
                                    <Meter percent={Math.max(c.percent, 1)} label={c.name} text={t("share.value", { percent: c.percent })} color={colors.ink} />
                                </View>
                            ))}
                        </View>
                    )}
                </View>
            )}
        </Sheet>
    );
}

function Section({ title, hint, children }: { title: string; hint?: string; children: React.ReactNode }) {
    return (
        <Sheet title={title}>
            {hint && <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingTop: 10 }}>{hint}</Text>}
            {children}
        </Sheet>
    );
}

function Item({ title, children }: { title?: string; children: React.ReactNode }) {
    const colors = useColors();
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4, borderBottomWidth: 1, borderColor: colors.rule }}>
            {title && <Text font="strong">{title}</Text>}
            {children}
        </View>
    );
}

/** Altında tek düğmesi olan satır; düğme yalnızca kullanıcının kaydını değiştirir. */
function Act({ title = false, label, name, done, send, children }: { title?: boolean; label: string; name: string; done: string; send: () => Promise<unknown>; children: React.ReactNode }) {
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    return (
        <Item title={title ? name : undefined}>
            {children}
            <LinkButton tone="accent" label={label} spoken={`${label}: ${name}`} onPress={() => busy === null && void act({ name: "act", send, done, failed: tError("failed") })} />
        </Item>
    );
}

function Cancelling({ rule }: { rule: RecurringRule }) {
    const t = useTranslations("subscriptions");
    const tCancel = useTranslations("cancelBy");
    const { date, money } = useFormat();
    const name = nameOf(rule);
    return (
        <Act title label={t("cancel.done")} name={name} done={t("cancel.marked", { name })} send={() => request("POST", `/subscriptions/${rule.id}/cancel`)}>
            <Text size="small" tone="ink2">{tCancel("line", { date: date(rule.cancel_by!) })}</Text>
            {rule.next_run_on !== null && <Text size="small" tone="ink2">{t("cancel.next", { amount: money(rule.amount, rule.currency), date: date(rule.next_run_on) })}</Text>}
        </Act>
    );
}

function Row({ item: { rule, yearly }, usage, cancelled }: { item: Subscription; usage: SubscriptionSummary["details"][number]["usage"]; cancelled: boolean }) {
    const t = useTranslations("subscriptions");
    const tRecurring = useTranslations("recurring");
    const { date, money } = useFormat();
    const tags = [rule.paused && (cancelled ? t("cancelled.tag") : tRecurring("list.paused")), usage !== null && t(`detail.usages.${usage}`), rule.amount_varies && t("bill")].filter((tag) => tag !== false);
    return (
        <LinkRow
            label={nameOf(rule)}
            detail={[tRecurring(`frequency.${rule.frequency}`, { interval: rule.interval }), rule.account ?? "—", !rule.paused && rule.next_run_on !== null && tRecurring("list.next", { date: date(rule.next_run_on) })].filter(Boolean).join(" · ")}
            below={tags.length > 0 && <View style={{ flexDirection: "row", flexWrap: "wrap", gap: 6 }}>{tags.map((tag) => <Tag key={tag}>{tag}</Tag>)}</View>}
            onPress={() => router.push({ pathname: "/abonelik", params: { id: rule.id } })}
        >
            <Text font="strong">{rule.amount_varies && <Text size="small" tone="ink3">{tRecurring("suggestions.approx")} </Text>}{money(rule.amount, rule.currency)}</Text>
            <Text size="small" tone="ink3">{t("perYear", { amount: money(yearly, rule.currency) })}</Text>
        </LinkRow>
    );
}
