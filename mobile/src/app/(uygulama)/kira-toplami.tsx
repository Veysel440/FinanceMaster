import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { RentTax } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

/** Evin yıllık kira toplamını elle yazma; boş bırakılırsa kayıtlara dönülür (ADR 0091). */
export default function RentTotalScreen() {
    const { id, year } = useLocalSearchParams<{ id: string; year: string }>();
    const t = useTranslations("rentTax");
    const form = useFormData(["rent-total", id, year], async (signal) => (await getData<RentTax>("/rent-tax", { year }, signal)).homes.find((h) => h.id === Number(id)) ?? null);
    return (
        <FormScreen title={t("total.summary")}>
            <Loaded query={form}>{(home) => (home === null ? <Notice tone="accent">{t("empty")}</Notice> : <TotalForm home={home} year={Number(year)} />)}</Loaded>
        </FormScreen>
    );
}

function TotalForm({ home, year }: { home: RentTax["homes"][number]; year: number }) {
    const t = useTranslations("rentTax");
    const tError = useTranslations("mobile.error");
    const { locale } = usePreferences();
    const { busy, error, save } = useWrite();
    const [total, setTotal] = useState(amountText(home.typed, locale));
    const empty = total.trim() === "";
    const submit = () => void save({ name: "save", send: () => request("PUT", `/rent-tax/homes/${home.id}/total`, { body: { year, total: empty ? null : normalizeAmountInput(total) } }), done: t(empty ? "toast.totalCleared" : "toast.totalSaved"), failed: tError("failed") });
    return (
        <>
            <Text tone="ink2">{home.name}</Text>
            <Field label={t("total.field", { year: String(year) })} hint={t("total.hint")} value={total} onChangeText={setTotal} keyboardType="decimal-pad" />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("total.save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
