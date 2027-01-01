import { useState } from "react";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { StockDay } from "@/api/types";
import { Button, Field, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { DAY_KINDS } from "@/utils/stocks";

/** Borsa günü ekleme (ADR 0098). Düzeltme yoktur: silinip yeniden eklenir. */
export default function StockDayForm() {
    const t = useTranslations("stocks.days");
    const tError = useTranslations("mobile.error");
    const { busy, error, save } = useWrite();
    const [kind, setKind] = useState<StockDay["kind"]>("stock_ipo");
    const [name, setName] = useState("");
    const [day, setDay] = useState<string | null>(null);
    const submit = () => void save({ name: "save", send: (idempotencyKey) => request("POST", "/stocks/days", { body: { kind, name: name.trim(), on_date: day }, idempotencyKey }), done: t("added"), failed: tError("failed") });
    return (
        <FormScreen title={t("add")}>
            <Select label={t("kind")} options={DAY_KINDS.map((value) => ({ value, label: t(`kinds.${value}`) }))} value={kind} onChange={setKind} />
            <Field label={t("name")} value={name} onChangeText={setName} maxLength={60} autoComplete="off" />
            <DateField label={t("date")} value={day} onChange={setDay} min={isoDate(new Date())} />
            <Text size="small" tone="ink3">{t("dateHint")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </FormScreen>
    );
}
