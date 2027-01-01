import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { StockWatch } from "@/api/types";
import { Button, Field, Loaded, Notice } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

/** Takip edilen hissenin notu (ADR 0097). */
export default function WatchNote() {
    const { code } = useLocalSearchParams<{ code: string }>();
    const t = useTranslations("stocks.watch");
    const form = useFormData(["stock-note", code], async (signal) => (await getData<StockWatch[]>("/stocks/watches", undefined, signal)).find((w) => w.live_code === code)?.note ?? "");
    return (
        <FormScreen title={`${code} · ${t("note")}`}>
            <Loaded query={form}>{(note) => <NoteForm code={code} initial={note} />}</Loaded>
        </FormScreen>
    );
}

function NoteForm({ code, initial }: { code: string; initial: string }) {
    const t = useTranslations("stocks.watch");
    const tError = useTranslations("mobile.error");
    const { busy, error, save } = useWrite();
    const [note, setNote] = useState(initial);
    const submit = () => void save({ name: "save", send: () => request("PUT", "/stocks/watches", { body: { code, note: note.trim() || null } }), done: t("noteSaved", { code }), failed: tError("failed") });
    return (
        <>
            <Field label={t("note")} hint={t("noteHint")} value={note} onChangeText={setNote} maxLength={200} multiline />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
