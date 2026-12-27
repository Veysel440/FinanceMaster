import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Goal } from "@/api/types";
import { Button, Field, Loaded, Notice, Segments, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Hedefe katkı: ayır ya da geri al. */
export default function ContributionScreen() {
    const { goal: id = "" } = useLocalSearchParams<{ goal: string }>();
    const t = useTranslations("goals.list");
    const form = useFormData(["contribution", id], (signal) => getData<Goal>(`/goals/${encodeURIComponent(id)}`, undefined, signal));
    return (
        <FormScreen title={form.data?.title ?? t("addContribution")}>
            <Loaded query={form}>{(goal) => <ContributionForm goal={goal} />}</Loaded>
        </FormScreen>
    );
}

function ContributionForm({ goal }: { goal: Goal }) {
    const t = useTranslations("goals.contribution");
    const tMobile = useTranslations("mobile.form");
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [kind, setKind] = useState<"deposit" | "withdraw">("deposit");
    const [amount, setAmount] = useState("");
    const [day, setDay] = useState(today);
    const [note, setNote] = useState("");

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("amountRequired"));
        const value = normalizeAmountInput(amount);
        const body = { amount: kind === "withdraw" ? `-${value}` : value, date: day, note: note.trim() || null };
        void save({
            name: "save",
            send: (idempotencyKey) => request("POST", `/goals/${goal.id}/contributions`, { body, idempotencyKey }),
            done: kind === "withdraw" ? t("withdrawn") : t("added"),
            failed: t("failed"),
        });
    };

    return (
        <>
            <Segments label={t("legend")} value={kind} onChange={setKind} options={[{ value: "deposit", label: t("deposit") }, { value: "withdraw", label: t("withdraw") }]} />
            <Field label={t("amount", { currency: goal.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" autoFocus />
            <DateField label={t("date")} value={day} onChange={setDay} max={today} />
            <Field label={`${t("note")} ${t("optional")}`} value={note} onChangeText={setNote} maxLength={255} />
            <Text size="small" tone="ink3">{tMobile("contributionHint")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy ? t("saving") : t("submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
