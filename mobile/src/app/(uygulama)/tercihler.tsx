import { useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Settings } from "@/api/types";
import { Button, Loaded, Notice, Select, Text, Toggle } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

const CURRENCIES = ["TRY", "USD", "EUR"] as const;
/** PaymentReminders::DAY_CHOICES; 0 kapalı. */
const REMINDER_DAYS = [0, 1, 2, 3, 5, 7];
const TOGGLES = [["spending_alerts", "spending"], ["recurring_suggestions", "recurringSuggestions"], ["inflation_notifications", "inflationNotifications"]] as const;

/** Ana para birimi ve hangi durumda bildirim gönderileceği; dil Ayarlar'dadır. */
export default function PreferencesScreen() {
    const t = useTranslations("mobile.account");
    const form = useFormData<Settings>(["settings"], (signal) => getData<Settings>("/settings", undefined, signal));
    return <FormScreen title={t("preferences")}><Loaded query={form}>{(settings) => <Form start={settings} />}</Loaded></FormScreen>;
}

function Form({ start }: { start: Settings }) {
    const t = useTranslations("settings");
    const client = useQueryClient();
    const { busy, error, save } = useWrite();
    const [currency, setCurrency] = useState(start.currency);
    const [days, setDays] = useState<number>(start.payment_reminder_days);
    const [on, setOn] = useState({ spending_alerts: start.spending_alerts, recurring_suggestions: start.recurring_suggestions, inflation_notifications: start.inflation_notifications });
    const submit = () =>
        save({
            name: "settings",
            send: () => request("PUT", "/settings", { body: { currency, locale: start.locale, payment_reminder_days: days, ...on } }),
            done: t("saved"),
            failed: t("saveFailed"),
        }, () => {
            // Ana birim bütün özetleri değiştirir.
            void client.invalidateQueries();
            router.back();
        });
    return (
        <>
            <Select<string> label={t("currency.label")} options={CURRENCIES.map((value) => ({ value, label: t(`currency.${value}`) }))} value={currency} onChange={(value) => setCurrency(value as Settings["currency"])} />
            <View style={{ gap: 6 }}>
                <Select label={t("reminder.label")} options={REMINDER_DAYS.map((value) => ({ value, label: value === 0 ? t("reminder.off") : t("reminder.days", { count: value }) }))} value={days} onChange={setDays} />
                <Text size="small" tone="ink3">{t("reminder.note")}</Text>
            </View>
            {TOGGLES.map(([field, text]) => <Toggle key={field} label={t(`${text}.label`)} hint={t(`${text}.note`)} value={on[field]} onChange={(value) => setOn({ ...on, [field]: value })} />)}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy ? t("saving") : t("save")} busy={busy !== null} onPress={() => void submit()} />
        </>
    );
}
