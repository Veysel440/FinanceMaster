import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Salary } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Loaded, Notice, Select, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

/** Maaşın bağlanacağı düzenli gelir ve yatan paranın hangi ayın maaşı olduğu (ADR 0101). */
export default function SalaryLinkScreen() {
    const t = useTranslations("salary.link");
    const salary = useFormData(["salary-link"], (signal) => getData<Salary>("/salary", undefined, signal));
    return (
        <FormScreen title={t("title")}>
            <Loaded query={salary}>{({ candidates }) => (candidates.length === 0 ? <Notice tone="accent">{t("none")}</Notice> : <LinkForm candidates={candidates} />)}</Loaded>
        </FormScreen>
    );
}

function LinkForm({ candidates }: { candidates: Salary["candidates"] }) {
    const t = useTranslations("salary.link");
    const tError = useTranslations("mobile.error");
    const { money } = useFormat();
    const { busy, error, save } = useWrite();
    const [rule, setRule] = useState(candidates[0].id);
    const [previous, setPrevious] = useState(0);
    const submit = () => void save({ name: "save", send: () => request("PUT", "/salary/link", { body: { recurring_rule_id: rule, previous_month: previous === 1 } }), done: t("linked"), failed: tError("failed") });
    return (
        <>
            <Text tone="ink2">{t("why")}</Text>
            <Select label={t("rule")} options={candidates.map((c) => ({ value: c.id, label: c.name, detail: money(c.amount, "TRY") }))} value={rule} onChange={setRule} />
            <Select label={t("month")} options={(t.raw("months") as string[]).map((label, value) => ({ value, label }))} value={previous} onChange={setPrevious} />
            <Text size="small" tone="ink3">{t("monthHint")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
