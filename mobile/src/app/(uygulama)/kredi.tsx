import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import React, { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, Loan } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, IconButton, Line, LinkButton, Loaded, Meter, Notice, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Pencil } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";

/** İlk açılışta gösterilen taksit ve ödeme sayısı. */
const SHOWN = 6;

export default function LoanScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("debts");
    const colors = useColors();
    const { date } = useFormat();
    const detail = useQuery({
        queryKey: ["ledger", "loans", id],
        queryFn: async ({ signal }) => {
            const [{ data, meta }, accounts] = await Promise.all([
                request<{ data: Loan; meta: { duplicate_rule: { id: number; name: string } | null } }>("GET", `/loans/${encodeURIComponent(id)}`, { signal }),
                getData<Account[]>("/accounts", undefined, signal),
            ]);
            return { loan: data, duplicate: meta.duplicate_rule, waiting: !accounts.some((a) => a.id === data.account_id) };
        },
    });
    const loan = detail.data?.loan;

    return (
        <Page
            back
            title={loan?.name ?? t("title")}
            onRefresh={detail.refetch}
            action={
                loan && (
                    <IconButton label={t("loan.edit")} onPress={() => router.push({ pathname: "/kredi-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                )
            }
        >
            <Loaded query={detail}>
                {({ loan: data, duplicate, waiting }) => (
                    <>
                        {data.status === "closed" ? (
                            <Text tone="ink2">{t("loan.finished", { date: date(data.closed_on ?? data.ends_on) })}</Text>
                        ) : (
                            <>
                                {waiting && <Notice>{t("loan.archived")}</Notice>}
                                {duplicate && (
                                    <View>
                                        <Notice tone="accent">{t("loan.duplicate", { name: duplicate.name })}</Notice>
                                        <LinkButton label={t("loan.duplicateAction")} onPress={() => router.push({ pathname: "/kural", params: { id: duplicate.id } })} />
                                    </View>
                                )}
                                <Open loan={data} />
                            </>
                        )}
                        <Paid loan={data} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Open({ loan }: { loan: Loan }) {
    const t = useTranslations("debts");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { date, day, money, month, percent } = useFormat();
    const [all, setAll] = useState(false);
    const amount = (value: string) => money(value, loan.currency);
    const upcoming = loan.upcoming ?? [];
    const next = upcoming.at(0);
    const progress = t("loans.progress", { paid: loan.paid_count, count: loan.installment_count });
    const strong = (text: string) => <Text font="strong">{text}</Text>;

    return (
        <>
            <Sheet>
                <Line label={t("loan.remaining")} hint={t("loan.remainingHint", { amount: amount(loan.principal) })}>{strong(amount(loan.remaining))}</Line>
                {next && <Line label={t("loan.monthly")} hint={t("loan.monthlyHint", { date: day(next.due_on), principal: amount(next.principal), interest: amount(next.interest) })}>{strong(amount(next.amount))}</Line>}
                <Line label={t("loan.ends")} hint={t("loan.endsHint", { count: upcoming.length })}>{strong(month(loan.ends_on))}</Line>
                <Line label={t("loan.interest")} hint={minorOf(loan.monthly_rate) === 0 ? t("loan.free") : t("loan.interestHint", { rate: tCharts("sharePercent", { value: percent(loan.monthly_rate) }) })}>{strong(amount(loan.remaining_interest))}</Line>
                <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4 }}>
                    <Meter percent={(loan.paid_count * 100) / loan.installment_count} label={loan.name} text={progress} color={colors.ink} />
                    <Text size="small" tone="ink2">{progress}</Text>
                </View>
            </Sheet>
            <Button label={t("extra.title")} onPress={() => router.push({ pathname: "/kredi-odeme", params: { id: loan.id } })} />
            <Sheet title={t("schedule.upcoming")} aside={<PartsNote />}>
                {(all ? upcoming : upcoming.slice(0, SHOWN)).map((row) => (
                    <Entry
                        key={row.number}
                        title={date(row.due_on)}
                        order={`${row.number}/${loan.installment_count}`}
                        detail={`${t("schedule.left")} ${amount(row.remaining)}`}
                        amount={amount(row.amount)}
                        parts={`${amount(row.principal)} + ${amount(row.interest)}`}
                    />
                ))}
                {!all && upcoming.length > SHOWN && <View style={{ paddingHorizontal: 16 }}><LinkButton label={t("schedule.all", { count: upcoming.length })} onPress={() => setAll(true)} /></View>}
            </Sheet>
        </>
    );
}

/** Yazılmış ödemeler, en yenisi üstte. Yalnızca en sondaki ara ödeme ya da erken kapama geri alınabilir. */
function Paid({ loan }: { loan: Loan }) {
    const t = useTranslations("debts.schedule");
    const tNav = useTranslations("common.nav");
    const tMobile = useTranslations("mobile");
    const tToast = useTranslations("debts.toast");
    const { date, money } = useFormat();
    const { busy, act } = useWrite();
    const [all, setAll] = useState(false);
    const payments = loan.payments ?? [];
    if (payments.length === 0) return null;

    const undo = async () => {
        if (busy !== null || !(await confirm(t("confirmUndo"), { yes: t("undo"), no: tNav("close") }))) return;
        await act({ name: "undo", send: (idempotencyKey) => request("POST", `/loans/${loan.id}/undo`, { idempotencyKey }), done: tToast("undone"), failed: tMobile("error.failed") });
    };

    return (
        <Sheet title={t("paid")} aside={<PartsNote />}>
            {loan.can_undo && <View style={{ paddingHorizontal: 16 }}><LinkButton label={t("undo")} onPress={() => void undo()} /></View>}
            {(all ? payments : payments.slice(0, SHOWN)).map((p, i) => (
                <Entry
                    key={p.id}
                    title={date(p.paid_on)}
                    order={p.number === null ? undefined : `${p.number}/${loan.installment_count}`}
                    detail={p.number === null ? t(i === 0 && loan.status === "closed" ? "early" : "extra") : p.transfer_id === null && p.transaction_id === null ? t("unposted") : ""}
                    amount={money(p.amount, loan.currency)}
                    parts={`${money(p.principal, loan.currency)} + ${money(p.interest, loan.currency)}`}
                />
            ))}
            {!all && payments.length > SHOWN && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tMobile("nav.older")} onPress={() => setAll(true)} /></View>}
        </Sheet>
    );
}

/** Satırların sağ altındaki iki tutarın ne olduğu. */
function PartsNote() {
    const t = useTranslations("debts.schedule");
    return <Text size="small" tone="ink3" style={{ flexShrink: 1, textAlign: "right" }}>{t("principal")} + {t("interest")}</Text>;
}

/** Taksit satırı: gün ve sıra; tutar, altında anapara + faiz. */
function Entry({ title, order, detail, amount, parts }: { title: string; order?: string; detail: string; amount: string; parts: string }) {
    const t = useTranslations("debts.schedule");
    const colors = useColors();
    const figures = { fontVariant: ["tabular-nums"], textAlign: "right" } as const;
    return (
        <View accessible accessibilityLabel={`${[title, order, detail, amount].filter(Boolean).join(", ")} (${t("principal")} + ${t("interest")}: ${parts})`} style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 2, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                <Text>{title}{order && <Text size="small" tone="ink3">  {order}</Text>}</Text>
                <Text style={figures}>{amount}</Text>
            </View>
            <View style={{ flexDirection: "row", flexWrap: "wrap", justifyContent: "space-between", columnGap: 12 }}>
                <Text size="small" tone="ink3">{detail}</Text>
                <Text size="small" tone="ink3" style={figures}>{parts}</Text>
            </View>
        </View>
    );
}
