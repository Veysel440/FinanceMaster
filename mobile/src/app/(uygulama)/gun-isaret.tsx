import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, SavingsCircle } from "@/api/types";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useCircleAmount } from "@/ui/useCircleAmount";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { accountCurrency, PORTFOLIO } from "@/utils/circle";
import { isoDate } from "@/utils/format";

type Round = SavingsCircle["rounds"][number];

/** Dönemi verdim/aldım işaretleme; istenirse hesaba ya da portföye de yazılır (ADR 0094). */
export default function CircleMarkScreen() {
    const { id, number } = useLocalSearchParams<{ id: string; number: string }>();
    const t = useTranslations("circle");
    const form = useFormData(["circle-mark", id, number], async (signal) => {
        const [circles, accounts] = await Promise.all([getData<SavingsCircle[]>("/savings-circles", undefined, signal), getData<Account[]>("/accounts", undefined, signal)]);
        const item = circles.find((c) => c.id === Number(id));
        return { item, round: item?.rounds.find((r) => r.number === Number(number) && r.done_on === null), accounts: accounts.filter((a) => a.type !== "credit_card") };
    });
    return (
        <FormScreen title={t("round.label", { number })}>
            <Loaded query={form}>{({ item, round, accounts }) => (item && round ? <MarkForm item={item} round={round} accounts={accounts} /> : <Notice tone="accent">{t("toast.marked")}</Notice>)}</Loaded>
        </FormScreen>
    );
}

function MarkForm({ item, round, accounts }: { item: SavingsCircle; round: Round; accounts: Account[] }) {
    const t = useTranslations("circle");
    const tError = useTranslations("mobile.error");
    const amount = useCircleAmount(item);
    const { busy, error, save } = useWrite();
    const today = isoDate(new Date());
    const { mine } = round;
    const currency = accountCurrency(item, mine);
    const targets = [
        { value: "", label: t("mark.none") },
        ...(item.asset === "try" ? [] : [{ value: PORTFOLIO, label: t(mine ? "mark.toPortfolio" : "mark.fromPortfolio") }]),
        ...accounts.filter((a) => a.currency === currency).map((a) => ({ value: String(a.id), label: a.name })),
    ];
    const [day, setDay] = useState(round.due_on < today ? round.due_on : today);
    // Gün boyunca aynı yer kullanılır: son seçilen hazır gelir; bu dönemde seçilemiyorsa boş kalır.
    const [target, setTarget] = useState(targets.some((o) => o.value === item.last_target) ? (item.last_target ?? "") : "");
    const [paid, setPaid] = useState("");
    const askPaid = item.currency === null && target !== "" && target !== PORTFOLIO;

    const submit = () => {
        const body = { done: true, done_on: day, target: target || null, paid: askPaid && paid.trim() !== "" ? normalizeAmountInput(paid) : null };
        void save({ name: "save", send: () => request("PUT", `/savings-circles/${item.id}/rounds/${round.number}/done`, { body }), done: t("toast.marked"), failed: tError("failed") });
    };

    return (
        <>
            <Text tone="ink2">{item.name}</Text>
            <Text font="strong">{t(mine ? "mark.taking" : "mark.giving", { amount: amount(round.amount) })}</Text>
            <DateField label={t("mark.day")} value={day} onChange={setDay} max={today} />
            <View style={{ gap: 6 }}>
                <Select label={t(mine ? "mark.to" : "mark.from")} options={targets} value={target} onChange={setTarget} />
                <Text size="small" tone="ink3">{t("mark.targetHint")}</Text>
            </View>
            {askPaid && <Field label={t("mark.paid")} hint={t("mark.paidHint")} value={paid} onChangeText={setPaid} placeholder="0,00" keyboardType="decimal-pad" />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(mine ? "round.markTaken" : "round.markGiven")} busy={busy !== null} onPress={submit} />
        </>
    );
}
