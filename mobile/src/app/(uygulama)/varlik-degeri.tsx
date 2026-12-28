import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { NetWorthItem } from "@/api/types";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Elle izlenen kalemin bir günkü değeri. */
export default function ItemValueScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("networth.item");
    const form = useFormData(["net-worth-value", id], (signal) => getData<NetWorthItem>(`/net-worth/items/${encodeURIComponent(id)}`, undefined, signal));
    return (
        <FormScreen title={form.data?.name ?? t("addValue")}>
            <Loaded query={form}>{(item) => <ValueForm item={item} />}</Loaded>
        </FormScreen>
    );
}

function ValueForm({ item }: { item: NetWorthItem }) {
    const t = useTranslations("networth");
    const tMobile = useTranslations("mobile");
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [amount, setAmount] = useState("");
    const [day, setDay] = useState(today);

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        // Aynı günün değeri üstüne yazılır; yinelenen istek ikinci kayıt açmaz.
        const body = { amount: normalizeAmountInput(amount), valued_on: day };
        void save({ name: "save", send: () => request("PUT", `/net-worth/items/${item.id}/values`, { body }), done: t("toast.valueSaved"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Field label={`${t("form.amount")} (${item.currency})`} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" autoFocus />
            <View style={{ gap: 6 }}>
                <DateField label={t("form.valuedOn")} value={day} onChange={setDay} max={today} />
                <Text size="small" tone="ink3">{t("item.addValueHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("item.saveValue")} busy={busy !== null} onPress={submit} />
        </>
    );
}
