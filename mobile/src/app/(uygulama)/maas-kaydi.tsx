import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Salary } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text, Toggle } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { monthKey } from "@/utils/salary";

const KINDS = ["salary", "extra"] as const;

/** Brüt maaş ya da o aya özel ödeme (ADR 0100); aynı ay yeniden yazılınca değişir. */
export default function SalaryEntryScreen() {
    const t = useTranslations("salary");
    const salary = useFormData(["salary-entry"], (signal) => getData<Salary>("/salary", undefined, signal));
    return (
        <FormScreen title={t("form.title")}>
            <Loaded query={salary}>
                {(data) => (data.known ? <EntryForm year={data.year} start={data.entries.length === 0 ? 1 : data.month} /> : <Notice tone="accent">{t("unknownYear", { year: String(data.year) })}</Notice>)}
            </Loaded>
        </FormScreen>
    );
}

function EntryForm({ year, start }: { year: number; start: number }) {
    const t = useTranslations("salary");
    const tMobile = useTranslations("mobile");
    const { month: monthText } = useFormat();
    const { busy, error, setError, save } = useWrite();
    const [kind, setKind] = useState<(typeof KINDS)[number]>("salary");
    const [month, setMonth] = useState(monthKey(year, start));
    const [gross, setGross] = useState("");
    const [newJob, setNewJob] = useState(false);
    const months = Array.from({ length: 12 }, (_, i) => monthKey(year, i + 1));

    const submit = () => {
        if (gross.trim() === "") return setError(tMobile("form.amountRequired"));
        const body = { kind, month, gross: normalizeAmountInput(gross), new_job: kind === "salary" && newJob };
        void save({ name: "save", send: () => request("PUT", "/salary/entries", { body }), done: t("saved"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Select label={t("form.kind")} options={KINDS.map((value) => ({ value, label: t(`form.kinds.${value}`) }))} value={kind} onChange={setKind} />
            <Select label={t("form.month")} options={months.map((value) => ({ value, label: monthText(value) }))} value={month} onChange={setMonth} />
            <Field label={t("form.gross")} hint={kind === "salary" ? t("form.grossHint") : undefined} value={gross} onChangeText={setGross} placeholder="0,00" keyboardType="decimal-pad" maxLength={20} />
            {kind === "salary" && <Toggle label={t("form.newJob")} hint={t("form.newJobHint")} value={newJob} onChange={setNewJob} />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.save")} busy={busy !== null} onPress={submit} />
            <Text size="small" tone="ink3">{t("form.replaces")}</Text>
        </>
    );
}
