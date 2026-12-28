import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import React from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { PersonalDebt } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, IconButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Pencil, Trash2 } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { usePerson } from "@/ui/usePerson";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Kişiyle borç ya da alacak: kalan ve geri ödemeler. */
export default function PersonalDebtScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("debts");
    const colors = useColors();
    const { date, money } = useFormat();
    const { hidden } = usePreferences();
    const person = usePerson();
    const detail = useQuery({ queryKey: ["ledger", "personal-debts", id], queryFn: ({ signal }) => getData<PersonalDebt>(`/personal-debts/${encodeURIComponent(id)}`, undefined, signal) });

    return (
        <Page
            back
            title={detail.data ? person(detail.data.person) : t("title")}
            onRefresh={detail.refetch}
            action={
                detail.data && (
                    <IconButton label={t("person.edit")} onPress={() => router.push({ pathname: "/kisi-borcu-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                )
            }
        >
            <Loaded query={detail}>
                {(debt) => {
                    const settled = debt.status === "settled";
                    const lent = debt.direction === "lent";
                    return (
                        <>
                            <View style={{ gap: 6 }}>
                                <Text tone="ink2">{t(lent ? "person.lentOn" : "person.borrowedOn", { date: date(debt.opened_on), amount: money(debt.amount, debt.currency) })}</Text>
                                <Text size="small" tone="ink2" font="strong" style={{ paddingTop: 8 }}>{t("person.remaining")}</Text>
                                <Text size="page" font="serif" style={{ fontVariant: ["lining-nums"] }}>{money(debt.remaining, debt.currency)}</Text>
                                <Text tone="ink2">
                                    {[settled ? t("person.settled") : debt.due_on ? t("people.due", { date: date(debt.due_on) }) : t("people.noDue"), debt.transfer_id !== null && t("person.linked")].filter(Boolean).join(" · ")}
                                </Text>
                                {!settled && debt.due_on && debt.due_on < isoDate(new Date()) && <Tag tone="danger">{t("people.overdue")}</Tag>}
                                {debt.note && !hidden && <Text tone="ink2">{debt.note}</Text>}
                            </View>
                            {!settled && <Button label={t(lent ? "person.payLent" : "person.payBorrowed")} onPress={() => router.push({ pathname: "/borc-odeme", params: { id: debt.id } })} />}
                            <Payments debt={debt} />
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function Payments({ debt }: { debt: PersonalDebt }) {
    const t = useTranslations("debts.person");
    const tToast = useTranslations("debts.toast");
    const tNav = useTranslations("common.nav");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date, money } = useFormat();
    const { busy, act } = useWrite();

    const remove = async (id: number) => {
        if (busy !== null || !(await confirm(t("confirmDeletePayment"), { yes: t("deletePayment"), no: tNav("close") }))) return;
        await act({ name: `delete-${id}`, send: () => request("DELETE", `/personal-debts/${debt.id}/payments/${id}`), done: tToast("paymentDeleted"), failed: tError("failed") });
    };

    return (
        <Sheet title={t("payments")}>
            {debt.payments.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("noPayments")}</Text>}
            {[...debt.payments].reverse().map((p) => (
                <View key={p.id} style={{ minHeight: 56, paddingLeft: 16, paddingRight: 4, flexDirection: "row", alignItems: "center", gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flex: 1, gap: 2, paddingVertical: 8 }}>
                        <Text>{date(p.paid_on)}</Text>
                        {p.transfer_id !== null && <Text size="small" tone="ink3">{t("linked")}</Text>}
                    </View>
                    <Text>{money(p.amount, debt.currency)}</Text>
                    <IconButton label={t("deletePaymentSr", { date: date(p.paid_on) })} onPress={() => void remove(p.id)}><Trash2 size={18} color={colors.ink3} /></IconButton>
                </View>
            ))}
        </Sheet>
    );
}
