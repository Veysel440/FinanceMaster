import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Goal } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { addDays, amountText, isoDate } from "@/utils/format";

/** Yeni hedef ya da `id` verilirse var olanın düzeltilmesi. */
export default function GoalFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("goals.form");
    const form = useFormData(["goal", id ?? "new"], async (signal) => (id ? getData<Goal>(`/goals/${encodeURIComponent(id)}`, undefined, signal) : null));
    return (
        <FormScreen title={id ? t("titleEdit") : t("titleNew")}>
            <Loaded query={form}>{(goal) => <GoalForm key={goal?.id ?? "new"} goal={goal} />}</Loaded>
        </FormScreen>
    );
}

function GoalForm({ goal }: { goal: Goal | null }) {
    const t = useTranslations("goals");
    const tMobile = useTranslations("mobile.form");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [title, setTitle] = useState(goal?.title ?? "");
    const [target, setTarget] = useState(amountText(goal?.target_amount, locale));
    const [opening, setOpening] = useState("");
    const tomorrow = addDays(isoDate(new Date()), 1);
    const [end, setEnd] = useState(goal?.end_date.slice(0, 10) ?? addDays(tomorrow, 364));

    const submit = () => {
        if (title.trim() === "") return setError(tMobile("titleRequired"));
        if (target.trim() === "") return setError(tMobile("amountRequired"));
        const body = { title: title.trim(), target_amount: normalizeAmountInput(target), end_date: end };
        void save(
            goal
                ? { name: "save", send: () => request("PUT", `/goals/${goal.id}`, { body }), done: t("toast.updated"), failed: t("toast.updateFailed") }
                : {
                      name: "save",
                      send: (idempotencyKey) => request("POST", "/goals", { body: { ...body, current_amount: normalizeAmountInput(opening) || undefined }, idempotencyKey }),
                      done: t("toast.created"),
                      failed: t("toast.createFailed"),
                  },
        );
    };

    const remove = async () => {
        if (goal === null || !(await confirm(t("toast.deleteConfirm"), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save(
            {
                name: "delete",
                send: () => request<{ result: "archived" | "deleted" }>("DELETE", `/goals/${goal.id}`),
                // Katkısı olan hedef silinmez, arşivlenir.
                done: ({ result }) => t(result === "archived" ? "toast.archived" : "toast.deleted"),
                failed: t("toast.deleteFailed"),
            },
            () => router.dismissTo("/hedefler"),
        );
    };

    return (
        <>
            <Field label={t("form.title")} value={title} onChangeText={setTitle} placeholder={t("form.titlePlaceholder")} maxLength={255} />
            <Field label={t("form.target", { currency: goal?.currency ?? user?.currency ?? "TRY" })} value={target} onChangeText={setTarget} placeholder={t("form.amountPlaceholder")} keyboardType="decimal-pad" />
            {goal === null && (
                <View style={{ gap: 6 }}>
                    <Field label={t("form.current")} value={opening} onChangeText={setOpening} placeholder={t("form.amountPlaceholder")} keyboardType="decimal-pad" />
                    <Text size="small" tone="ink3">{t("form.currentHint")}</Text>
                </View>
            )}
            <DateField label={t("form.endDate")} value={end} onChange={setEnd} min={tomorrow} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : goal ? t("form.update") : t("form.create")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {goal && <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
