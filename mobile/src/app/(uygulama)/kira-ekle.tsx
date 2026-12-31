import { router } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { RentCandidate } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Var olan düzenli ödemeyi kira olarak ekler (ADR 0085). */
export default function RentFormScreen() {
    const t = useTranslations("rent.form");
    const candidates = useFormData(["rent-candidates"], (signal) => getData<RentCandidate[]>("/rents/candidates", undefined, signal));
    return (
        <FormScreen title={t("title")}>
            <Loaded query={candidates}>
                {(rules) =>
                    rules.length === 0 ? (
                        <>
                            <Notice tone="accent">{t("noRules")}</Notice>
                            <Button label={t("addRule")} onPress={() => router.replace("/kural")} />
                        </>
                    ) : (
                        <RentForm rules={rules} />
                    )
                }
            </Loaded>
        </FormScreen>
    );
}

function RentForm({ rules }: { rules: RentCandidate[] }) {
    const t = useTranslations("rent");
    const tError = useTranslations("mobile.error");
    const { money } = useFormat();
    const { busy, error, save } = useWrite();
    const [ruleId, setRuleId] = useState(rules[0].recurring_rule_id);
    const [startedOn, setStartedOn] = useState<string | null>(null);
    // Eksik alanı sunucu alanın adıyla söyler.
    const submit = () => void save({ name: "save", send: (idempotencyKey) => request("POST", "/rents", { body: { recurring_rule_id: ruleId, started_on: startedOn }, idempotencyKey }), done: t("added"), failed: tError("failed") });
    return (
        <>
            <Select label={t("form.rule")} options={rules.map((r) => ({ value: r.recurring_rule_id, label: r.name || "—", detail: money(r.amount, "TRY") }))} value={ruleId} onChange={setRuleId} />
            <DateField label={t("form.startedOn")} value={startedOn} onChange={setStartedOn} max={isoDate(new Date())} />
            <Text size="small" tone="ink3">{t("form.startedOnHint")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
