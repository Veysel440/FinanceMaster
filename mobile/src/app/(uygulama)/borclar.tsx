import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { request } from "@/api/client";
import type { Loan, LoanTotal, PersonalDebt, PersonalDebtTotal } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, LinkButton, LinkRow, Loaded, Meter, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { usePerson } from "@/ui/usePerson";
import { isoDate } from "@/utils/format";

const openLoan = (id: number) => router.push({ pathname: "/kredi", params: { id } });
const openDebt = (id: number) => router.push({ pathname: "/kisi-borcu", params: { id } });

/** Krediler, kişilere borçlar ve alacaklar. */
export default function Debts() {
    const t = useTranslations("debts");
    const page = useQuery({
        queryKey: ["ledger", "debts"],
        queryFn: async ({ signal }) => {
            const [loans, people] = await Promise.all([
                request<{ data: Loan[]; meta: { totals: LoanTotal[] } }>("GET", "/loans", { signal }),
                request<{ data: PersonalDebt[]; meta: { totals: PersonalDebtTotal[] } }>("GET", "/personal-debts", { signal }),
            ]);
            return { loans, people };
        },
    });

    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <View style={{ gap: 10 }}>
                <Button label={t("loans.add")} onPress={() => router.push("/kredi-duzenle")} />
                <Button variant="quiet" label={t("person.add")} onPress={() => router.push("/kisi-borcu-duzenle")} />
                {page.data?.loans.data.some((l) => l.status === "open") && <Button variant="quiet" label={t("payoff.title")} onPress={() => router.push("/fazladan")} />}
            </View>
            <Loaded query={page}>
                {({ loans, people }) =>
                    loans.data.length + people.data.length === 0 ? (
                        <Sheet><Empty title={t("empty.title")} hint={t("empty.text")} /></Sheet>
                    ) : (
                        <>
                            <Totals loans={loans.meta.totals} people={people.meta.totals} />
                            <Loans loans={loans.data.filter((l) => l.status === "open")} />
                            <People debts={people.data.filter((d) => d.status === "open")} />
                            <Closed loans={loans.data.filter((l) => l.status === "closed")} debts={people.data.filter((d) => d.status === "settled")} />
                        </>
                    )
                }
            </Loaded>
        </Page>
    );
}

/** Para birimleri birbirine eklenmez: her birimin kendi özeti vardır. */
function Totals({ loans, people }: { loans: LoanTotal[]; people: PersonalDebtTotal[] }) {
    const t = useTranslations("debts.totals");
    const { money } = useFormat();
    const currencies = [...new Set([...loans, ...people].map((x) => x.currency))];
    return currencies.map((currency) => {
        const loan = loans.find((x) => x.currency === currency);
        const person = people.find((x) => x.currency === currency);
        const amount = (value?: string) => (minorOf(value) > 0 ? <Text font="strong">{money(value ?? 0, currency)}</Text> : <Text tone="ink3">{t("none")}</Text>);
        return (
            <Sheet key={currency} title={currencies.length > 1 ? currency : undefined}>
                <Line label={t("loans")} hint={loan && minorOf(loan.remaining) > 0 ? t("loansHint", { monthly: money(loan.monthly, currency), interest: money(loan.remaining_interest, currency) }) : undefined}>{amount(loan?.remaining)}</Line>
                <Line label={t("borrowed")}>{amount(person?.borrowed)}</Line>
                <Line label={t("lent")} last>{amount(person?.lent)}</Line>
            </Sheet>
        );
    });
}

function Loans({ loans }: { loans: Loan[] }) {
    const t = useTranslations("debts.loans");
    const colors = useColors();
    const { day, money, month } = useFormat();
    return (
        <Sheet title={t("title")}>
            {loans.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("empty")}</Text>}
            {loans.map((loan) => {
                const progress = t("progress", { paid: loan.paid_count, count: loan.installment_count });
                return (
                    <LinkRow
                        key={loan.id}
                        label={loan.name}
                        onPress={() => openLoan(loan.id)}
                        below={
                            <>
                                <Meter percent={(loan.paid_count * 100) / loan.installment_count} label={loan.name} text={progress} color={colors.ink} />
                                <Text size="small" tone="ink3">
                                    {[
                                        progress,
                                        // Son taksit diğerlerinden küçük olabilir.
                                        loan.next_due_on && `${t("next", { date: day(loan.next_due_on) })}, ${money(loan.paid_count + 1 === loan.installment_count ? loan.last_installment : loan.installment, loan.currency)}`,
                                        t("ends", { date: month(loan.ends_on) }),
                                    ].filter(Boolean).join(" · ")}
                                </Text>
                            </>
                        }
                    >
                        <Text font="strong">{money(loan.remaining, loan.currency)}</Text>
                    </LinkRow>
                );
            })}
        </Sheet>
    );
}

function People({ debts }: { debts: PersonalDebt[] }) {
    const t = useTranslations("debts.people");
    const { date, money } = useFormat();
    const person = usePerson();
    const today = isoDate(new Date());
    return (
        <Sheet title={t("title")}>
            {debts.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("empty")}</Text>}
            {(["lent", "borrowed"] as const).map((side) => {
                const rows = debts.filter((d) => d.direction === side);
                if (rows.length === 0) return null;
                return (
                    <View key={side}>
                        <Text size="small" font="strong" tone="ink2" accessibilityRole="header" style={{ paddingHorizontal: 16, paddingTop: 14 }}>{t(side)}</Text>
                        {rows.map((debt) => (
                            <LinkRow
                                key={debt.id}
                                label={person(debt.person)}
                                detail={[debt.due_on ? t("due", { date: date(debt.due_on) }) : t("noDue"), minorOf(debt.paid) > 0 && t("of", { amount: money(debt.amount, debt.currency) })].filter(Boolean).join(" · ")}
                                below={debt.due_on && debt.due_on < today && <Tag tone="danger">{t("overdue")}</Tag>}
                                onPress={() => openDebt(debt.id)}
                            >
                                <Text>{money(debt.remaining, debt.currency)}</Text>
                            </LinkRow>
                        ))}
                    </View>
                );
            })}
        </Sheet>
    );
}

function Closed({ loans, debts }: { loans: Loan[]; debts: PersonalDebt[] }) {
    const t = useTranslations("debts");
    const { date, money } = useFormat();
    const person = usePerson();
    const [open, setOpen] = useState(false);
    if (loans.length + debts.length === 0) return null;
    return (
        <View style={{ gap: 6 }}>
            <LinkButton label={`${t("people.settled")} (${loans.length + debts.length})`} onPress={() => setOpen(!open)} />
            {open && (
                <Sheet>
                    {loans.map((loan) => <LinkRow key={loan.id} label={loan.name} detail={t("loans.closedOn", { date: date(loan.closed_on ?? loan.ends_on) })} onPress={() => openLoan(loan.id)} />)}
                    {debts.map((debt) => <LinkRow key={debt.id} label={person(debt.person)} detail={t("people.settledAmount", { amount: money(debt.amount, debt.currency) })} onPress={() => openDebt(debt.id)} />)}
                </Sheet>
            )}
        </View>
    );
}
