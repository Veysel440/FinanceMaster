import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Category } from "@/api/types";
import { Button, Field, Loaded, Notice } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";

/** Yeni kategori ya da `id` verilirse var olanı yeniden adlandırma ve silme. */
export default function CategoryScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("categories.form");
    const form = useFormData(["category", id ?? "new"], async (signal) => (id ? getData<Category>(`/categories/${encodeURIComponent(id)}`, undefined, signal) : null));
    return (
        <FormScreen title={t(id ? "renameLabel" : "newLabel")}>
            <Loaded query={form}>{(category) => <CategoryForm category={category} />}</Loaded>
        </FormScreen>
    );
}

function CategoryForm({ category }: { category: Category | null }) {
    const t = useTranslations("categories");
    const tForm = useTranslations("mobile.form");
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(category?.name ?? "");

    const submit = () => {
        const body = { name: name.trim() };
        if (body.name === "") return setError(tForm("titleRequired"));
        void save(
            category
                ? { name: "save", send: () => request("PUT", `/categories/${category.id}`, { body }), done: t("toast.updated"), failed: t("toast.updateFailed") }
                : { name: "save", send: () => request("POST", "/categories", { body }), done: t("toast.created"), failed: t("toast.createFailed") },
        );
    };
    const remove = async () => {
        if (category === null || !(await confirm(t("toast.deleteConfirm"), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/categories/${category.id}`), done: t("toast.deleted"), failed: t("toast.deleteFailed") });
    };

    return (
        <>
            <Field label={t(category ? "form.renameLabel" : "form.newLabel")} value={name} onChangeText={setName} placeholder={t("form.placeholder")} maxLength={255} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : t(category ? "form.update" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {category && <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
