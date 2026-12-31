import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { fromMinor } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { CardOverview, CardsData, InstallmentPlan } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, IconButton, Line, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { Columns, Legend } from "@/ui/Columns";
import { confirm } from "@/ui/confirm";
import { Pencil } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { payoffCards } from "@/utils/cardPayoff";
import { isoDate } from "@/utils/format";

const addCard = () => router.push({ pathname: "/hesap-duzenle", params: { type: "credit_card" } });

export default function Cards() {
    const t = useTranslations("cards");
    const tTrial = useTranslations("trial");
    const tPayoff = useTranslations("cardPayoff");
    const { user } = useAuth();
    const page = useQuery({
        queryKey: ["ledger", "cards"],
        queryFn: async ({ signal }) => {
            const [overview, plans] = await Promise.all([getData<CardsData>("/cards", undefined, signal), getData<InstallmentPlan[]>("/installment-plans", undefined, signal)]);
            return { ...overview, plans };
        },
    });

    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Loaded query={page}>
                {({ cards, schedule, plans }) => {
                    const currencies = [...new Set(schedule.map((s) => s.currency))];
                    return cards.length === 0 ? (
                        <>
                            <Sheet><Empty title={t("empty.title")} hint={t("empty.hint")} /></Sheet>
                            <Button label={t("empty.action")} onPress={addCard} />
                        </>
                    ) : (
                        <>
                            <Button label={t("form.title")} onPress={() => router.push("/taksit")} />
                            <Button variant="quiet" label={tTrial("title")} onPress={() => router.push("/taksit-dene")} />
                            {Object.values(payoffCards(cards)).flat().length > 0 && <Button variant="quiet" label={tPayoff("title")} onPress={() => router.push("/borctan-cikis")} />}
                            <Button variant="quiet" label={t("empty.action")} onPress={addCard} />
                            {cards.map((card) => <CardSheet key={card.account_id} card={card} plans={plans.filter((p) => p.account_id === card.account_id)} />)}
                            {(currencies.length > 0 ? currencies : [user?.currency ?? "TRY"]).map((currency) => <Schedule key={currency} schedule={schedule} currency={currency} named={currencies.length > 1} />)}
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function CardSheet({ card, plans }: { card: CardOverview; plans: InstallmentPlan[] }) {
    const t = useTranslations("cards.card");
    const tCarried = useTranslations();
    const tAccounts = useTranslations("accounts.balances");
    const colors = useColors();
    const { money, date } = useFormat();
    const [showFinished, setShowFinished] = useState(false);
    const amount = (minor: number) => money(fromMinor(minor), card.currency);
    const active = plans.filter((p) => p.status === "active");
    const finished = plans.filter((p) => p.status !== "active");
    const edit = () => router.push({ pathname: "/hesap-duzenle", params: { id: card.account_id } });
    const { last_statement: last, current_period: current } = card;

    return (
        <Sheet title={card.name} aside={<IconButton label={tAccounts("editItem", { name: card.name })} onPress={edit}><Pencil size={20} color={colors.ink2} /></IconButton>}>
            <Line label={t("debt")}><Text font="strong" tone={card.debt_minor > 0 ? "danger" : "ink"}>{amount(card.debt_minor)}</Text></Line>
            {card.carried_over_minor > 0 && <Text size="small" tone={card.past_due ? "danger" : "ink2"} style={{ paddingHorizontal: 16, paddingTop: 10 }}>{tCarried("carriedOver", { amount: amount(card.carried_over_minor) })}</Text>}
            <Limit card={card} />
            {last && current ? (
                <>
                    <Statement
                        heading={t("lastStatement")}
                        dates={t("closedOn", { date: date(last.closing_on) })}
                        rows={[[t("statementAmount"), amount(last.amount_minor)], [t("paid"), amount(last.paid_minor)]]}
                        total={[t("remaining"), amount(last.remaining_minor)]}
                        due={last.due_on}
                        daysLeft={last.days_left}
                        settled={last.remaining_minor === 0}
                    />
                    <Statement
                        heading={t("openPeriod")}
                        dates={t("periodRange", { start: date(current.start_on), end: date(current.closing_on) })}
                        rows={[[t("spentSoFar"), amount(current.spent_minor)], [t("upcomingInstallments"), amount(current.upcoming_installments_minor)]]}
                        total={[t("estimated"), amount(current.spent_minor + current.upcoming_installments_minor)]}
                        due={current.due_on}
                    />
                </>
            ) : (
                <View style={{ paddingHorizontal: 16, paddingTop: 16 }}>
                    <Text tone="ink2">{t("noCycle")}</Text>
                    <LinkButton label={t("setCycle")} onPress={edit} />
                </View>
            )}
            <Text size="small" font="strong" tone="ink2" accessibilityRole="header" style={{ paddingHorizontal: 16, paddingTop: 14, paddingBottom: plans.length === 0 ? 12 : 0 }}>{t("installments", { count: active.length })}</Text>
            {active.map((plan) => <Plan key={plan.id} plan={plan} />)}
            {finished.length > 0 && (
                <View style={{ paddingHorizontal: 16 }}>
                    <LinkButton label={t("finished", { count: finished.length })} onPress={() => setShowFinished(!showFinished)} />
                </View>
            )}
            {showFinished && finished.map((plan) => <Plan key={plan.id} plan={plan} />)}
        </Sheet>
    );
}

/** Limit: borç düz, bekleyen taksitler turuncu, kalanı boş. */
function Limit({ card }: { card: CardOverview }) {
    const t = useTranslations("cards.card");
    const colors = useColors();
    const { money } = useFormat();
    const { hidden } = usePreferences();
    const limit = card.limit_minor ?? 0;
    const available = card.available_minor ?? 0;
    const amount = (minor: number) => `${minor < 0 ? "−" : ""}${money(fromMinor(minor), card.currency)}`;
    if (limit <= 0) return <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingVertical: 10 }}>{t("noLimit")}</Text>;

    const debt = Math.min(Math.max(card.debt_minor, 0), limit);
    const pending = Math.min(card.pending_installments_minor, limit - debt);
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 8 }}>
            <View style={{ flexDirection: "row", flexWrap: "wrap", justifyContent: "space-between", alignItems: "baseline", columnGap: 12 }}>
                <Text tone="ink2">{t("available")}</Text>
                <Text font="strong" tone={available < 0 ? "danger" : "ink"}>{amount(available)}<Text size="small" tone="ink3"> / {amount(limit)}</Text></Text>
            </View>
            {!hidden && (
                <View
                    accessible
                    accessibilityRole="image"
                    accessibilityLabel={t("limitLabel", { debt: amount(card.debt_minor), pending: amount(card.pending_installments_minor), available: amount(available) })}
                    style={{ flexDirection: "row", gap: 2, height: 10, borderRadius: 2, overflow: "hidden", backgroundColor: colors.paper2 }}
                >
                    {debt > 0 && <View style={{ width: `${(debt * 100) / limit}%`, backgroundColor: available < 0 ? colors.danger : colors.ink }} />}
                    <View style={{ width: `${(pending * 100) / limit}%`, backgroundColor: colors.accent }} />
                </View>
            )}
            <View style={{ marginHorizontal: -16, marginBottom: -12 }}>
                <Legend items={[{ color: colors.ink, label: `${t("legendDebt")} ${amount(card.debt_minor)}` }, { color: colors.accent, label: `${t("legendPending")} ${amount(card.pending_installments_minor)}` }]} />
            </View>
        </View>
    );
}

type StatementProps = { heading: string; dates: string; rows: [string, string][]; total: [string, string]; due: string; daysLeft?: number; settled?: boolean };

/** Ekstre fişi: satırlar, toplam ve son ödeme günü. */
function Statement({ heading, dates, rows, total, due, daysLeft, settled = false }: StatementProps) {
    const t = useTranslations("cards.card");
    const colors = useColors();
    const { date } = useFormat();
    const open = daysLeft !== undefined && !settled;
    return (
        <View style={{ marginHorizontal: 16, marginTop: 10, padding: 12, gap: 6, borderWidth: 1, borderColor: colors.rule, borderRadius: 3, backgroundColor: colors.paper }}>
            <View style={{ flexDirection: "row", flexWrap: "wrap", justifyContent: "space-between", alignItems: "baseline", columnGap: 12 }}>
                <Text font="serif">{heading}</Text>
                <Text size="small" tone="ink3">{dates}</Text>
            </View>
            {[...rows, total].map(([label, value], i) => {
                const sum = i === rows.length;
                return (
                    <View key={label} style={{ flexDirection: "row", justifyContent: "space-between", gap: 12, paddingTop: sum ? 6 : 0, borderTopWidth: sum ? 1 : 0, borderColor: colors.ink }}>
                        <Text tone={sum ? "ink" : "ink2"} font={sum ? "strong" : "text"} style={{ flexShrink: 1 }}>{label}</Text>
                        <Text font={sum ? "strong" : "text"} style={{ fontVariant: ["tabular-nums"] }}>{value}</Text>
                    </View>
                );
            })}
            <View style={{ flexDirection: "row", alignItems: "center", flexWrap: "wrap", gap: 8 }}>
                <Text size="small" tone="ink2">{t("dueOn", { date: date(due) })}</Text>
                {settled && <Tag tone="income">{t("settled")}</Tag>}
                {open && daysLeft < 0 && <Tag tone="danger">{t("late")}</Tag>}
                {open && daysLeft >= 0 && daysLeft <= 3 && <Tag tone="danger">{t("daysLeft", { count: daysLeft })}</Tag>}
            </View>
        </View>
    );
}

function Plan({ plan }: { plan: InstallmentPlan }) {
    const t = useTranslations("cards");
    const tNav = useTranslations("common.nav");
    const colors = useColors();
    const { money, date } = useFormat();
    const { busy, act } = useWrite();
    const active = plan.status === "active";
    const name = plan.description || plan.category;

    const run = async (action: "close" | "cancel" | "delete") => {
        if (busy !== null || !(await confirm(t(`confirm.${action}`, { name }), { yes: t(`plan.${action}`), no: tNav("close") }))) return;
        await act({
            name: action,
            send: () => (action === "delete" ? request("DELETE", `/installment-plans/${plan.id}`) : request("POST", `/installment-plans/${plan.id}/${action}`)),
            done: t(`toast.${action}`),
            failed: t("toast.failed"),
        });
    };

    return (
        <View style={{ paddingHorizontal: 16, paddingTop: 12, gap: 6, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                <Text numberOfLines={2} style={{ flex: 1 }}>{name}</Text>
                <Text>{t("plan.perMonth", { amount: money(plan.installment, plan.currency) })}</Text>
            </View>
            <Text size="small" tone="ink3">{[plan.category, t("plan.bought", { date: date(plan.purchase_date) }), money(plan.total, plan.currency)].join(" · ")}</Text>
            <View accessible accessibilityRole="image" accessibilityLabel={t("plan.progress", { posted: plan.posted_count, count: plan.installment_count })} style={{ flexDirection: "row", alignItems: "center", gap: 10 }}>
                <View style={{ flex: 1, flexDirection: "row", gap: 2 }}>
                    {Array.from({ length: plan.installment_count }, (_, i) => (
                        <View key={i} style={{ flex: 1, height: 6, borderRadius: 1, borderWidth: i < plan.posted_count ? 0 : 1, borderColor: colors.ruleStrong, backgroundColor: i < plan.posted_count ? colors.ink : "transparent" }} />
                    ))}
                </View>
                <Text size="small" tone="ink2">{plan.posted_count}/{plan.installment_count}</Text>
            </View>
            {active ? (
                <Text size="small" tone="ink2">{[t("plan.remaining", { amount: money(plan.remaining, plan.currency) }), plan.next_charge_on && t("plan.next", { date: date(plan.next_charge_on) })].filter(Boolean).join(" · ")}</Text>
            ) : (
                <Tag tone={plan.status === "completed" ? "income" : "ink2"}>{t(`plan.status.${plan.status}`)}</Tag>
            )}
            <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 18 }}>
                {active && <LinkButton label={t("plan.close")} onPress={() => void run("close")} />}
                {active && <LinkButton label={t("plan.cancel")} onPress={() => void run("cancel")} />}
                <LinkButton label={t("plan.delete")} tone="danger" onPress={() => void run("delete")} />
            </View>
        </View>
    );
}

/** Önümüzdeki 12 ayın taksit yükü; her para biriminin kendi grafiği vardır. */
function Schedule({ schedule, currency, named }: { schedule: CardsData["schedule"]; currency: string; named: boolean }) {
    const t = useTranslations("cards.schedule");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { money, month: monthName, shortMonth } = useFormat();
    const { hidden } = usePreferences();
    const thisMonth = isoDate(new Date()).slice(0, 7);
    const [selected, setSelected] = useState(thisMonth);
    const months = Array.from({ length: 12 }, (_, i) => shiftMonth(thisMonth, i));
    const minor = (month: string) => schedule.find((s) => s.month === month && s.currency === currency)?.amount_minor ?? 0;
    const amount = (value: number) => money(fromMinor(value), currency);
    const total = months.reduce((sum, m) => sum + minor(m), 0);

    return (
        <Sheet title={t("title")} aside={named && <Text size="small" tone="ink3">{currency}</Text>}>
            {total === 0 ? (
                <Text tone="ink2" style={{ padding: 16 }}>{t("empty")}</Text>
            ) : (
                <>
                    <Line label={t("total", { amount: amount(total) })} last>{null}</Line>
                    {hidden ? (
                        <Text tone="ink2" style={{ paddingHorizontal: 16, paddingBottom: 16 }}>{tCharts("hidden")}</Text>
                    ) : (
                        <>
                            <Text font="strong" style={{ paddingHorizontal: 16, paddingBottom: 8 }}>{monthName(selected)}: {amount(minor(selected))}</Text>
                            <Columns
                                columns={months.map((m) => ({ key: m, label: shortMonth(m), spoken: `${monthName(m)}: ${amount(minor(m))}`, bars: [{ minor: minor(m), color: colors.accent }] }))}
                                selected={selected}
                                onSelect={setSelected}
                            />
                        </>
                    )}
                </>
            )}
        </Sheet>
    );
}
