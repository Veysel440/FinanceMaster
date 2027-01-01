import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { SavingsCircle } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

/** Dönemin toplanma günü ve sırası gelen kişi. */
export default function CircleRoundScreen() {
    const { id, number } = useLocalSearchParams<{ id: string; number: string }>();
    const t = useTranslations("circle");
    const form = useFormData(["circle-round", id, number], async (signal) => {
        const item = (await getData<SavingsCircle[]>("/savings-circles", undefined, signal)).find((c) => c.id === Number(id));
        return { item, round: item?.rounds.find((r) => r.number === Number(number)) };
    });
    return (
        <FormScreen title={t("round.label", { number })}>
            <Loaded query={form}>{({ item, round }) => (item && round ? <RoundForm item={item} round={round} /> : <Notice tone="accent">{t("empty")}</Notice>)}</Loaded>
        </FormScreen>
    );
}

function RoundForm({ item, round }: { item: SavingsCircle; round: SavingsCircle["rounds"][number] }) {
    const t = useTranslations("circle");
    const tError = useTranslations("mobile.error");
    const { hidden } = usePreferences();
    const { busy, error, save } = useWrite();
    const [day, setDay] = useState(round.due_on);
    const [person, setPerson] = useState(round.person ?? "");
    // Tutarlar gizliyken ad da yazılmaz; gönderilmeyen ad sunucuda korunur.
    const asksPerson = !round.mine && !hidden;

    const submit = () => {
        const body = { due_on: day, ...(asksPerson ? { person: person.trim() || null } : {}) };
        void save({ name: "save", send: () => request("PUT", `/savings-circles/${item.id}/rounds/${round.number}`, { body }), done: t("toast.roundUpdated"), failed: tError("failed") });
    };

    return (
        <>
            <Text tone="ink2">{item.name}</Text>
            <DateField label={t("round.due_on")} value={day} onChange={setDay} />
            {asksPerson && <Field label={t("round.person")} hint={t("round.personHint")} value={person} onChangeText={setPerson} maxLength={60} autoComplete="off" />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
