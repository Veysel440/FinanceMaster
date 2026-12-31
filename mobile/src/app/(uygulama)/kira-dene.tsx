import { useMutation } from "@tanstack/react-query";
import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Rent } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Loaded, Notice, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { RentAsked, RentCap } from "@/ui/Rent";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

type Input = { asked: string; rent: string; rate: string };

/** İstenen kirayı tavanla karşılaştırır; düzenli ödeme yalnızca onayla değişir (ADR 0085, 0088). */
export default function RentTrialScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("rent");
    const tMobile = useTranslations("mobile");
    const errorText = useErrorText();
    const [input, setInput] = useState<Input>({ asked: "", rent: "", rate: "" });
    const [missing, setMissing] = useState(false);
    const rent = useFormData(["rent", id], async (signal) => (await getData<Rent[]>("/rents", undefined, signal)).find((r) => r.id === Number(id)) ?? null);
    const amount = (text: string) => normalizeAmountInput(text) || null;
    const trial = useMutation({
        mutationFn: async () => (await request<{ data: Rent }>("POST", `/rents/${id}/trial`, { body: { asked: amount(input.asked), rent: amount(input.rent), rate: amount(input.rate) } })).data,
    });
    const submit = () => {
        const empty = input.asked.trim() === "";
        setMissing(empty);
        if (!empty) trial.mutate();
    };
    const error = missing ? tMobile("form.amountRequired") : trial.isError ? errorText(trial.error, tMobile("error.failed")) : null;
    const set = (field: keyof Input) => (value: string) => setInput({ ...input, [field]: value });

    return (
        // Anahtar değişince sonuç sayfanın başından açılır.
        <FormScreen key={trial.data ? "result" : "form"} title={t("try.title")}>
            {trial.data ? (
                <Result rent={trial.data} previous={amount(input.rent)} onAgain={trial.reset} />
            ) : (
                <Loaded query={rent}>
                    {(found) =>
                        !found?.renewal ? (
                            <Notice tone="accent">{t(found ? "foreign" : "empty")}</Notice>
                        ) : (
                            <>
                                <RentCap renewal={found.renewal} />
                                <Field label={t("try.asked")} value={input.asked} onChangeText={set("asked")} keyboardType="decimal-pad" autoFocus />
                                <Field label={t("try.rent")} hint={t("try.rentHint")} value={input.rent} onChangeText={set("rent")} keyboardType="decimal-pad" />
                                {found.renewal.rate_kind !== "official" && <Field label={t("try.rate")} hint={t("try.rateHint")} value={input.rate} onChangeText={set("rate")} keyboardType="decimal-pad" />}
                                {error !== null && <Notice>{error}</Notice>}
                                <Button label={t("try.submit")} busy={trial.isPending} onPress={submit} />
                            </>
                        )
                    }
                </Loaded>
            )}
        </FormScreen>
    );
}

function Result({ rent: { id, renewal, asked }, previous, onAgain }: { rent: Rent; previous: string | null; onAgain: () => void }) {
    const t = useTranslations("rent");
    const tMobile = useTranslations("mobile");
    const tNav = useTranslations("common.nav");
    const { hidden } = usePreferences();
    const { date, money } = useFormat();
    const { busy, error, save } = useWrite();
    if (renewal === null || asked === null) return null;
    const { amount, from } = asked;
    const apply = async () => {
        if (from !== null && (await confirm(t("apply.confirm", { date: date(from), amount: money(amount, "TRY") }), { yes: t("apply.submit"), no: tNav("close") }))) {
            await save({ name: "apply", send: () => request("PUT", `/rents/${id}/amount`, { body: { amount, rent: previous } }), done: t("apply.done"), failed: tMobile("error.failed") });
        }
    };
    return (
        <>
            <RentCap renewal={renewal} />
            <RentAsked asked={asked} estimate={renewal.rate_kind === "estimate"} />
            {error !== null && <Notice>{error}</Notice>}
            {asked.state === "ready" && !hidden && <Button label={t("apply.submit")} busy={busy !== null} onPress={() => void apply()} />}
            <LinkButton label={tMobile("payoff.again")} onPress={onAgain} />
        </>
    );
}
