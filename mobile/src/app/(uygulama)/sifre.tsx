import { router } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { Button, Field, Notice, Text } from "@/ui";
import { notify } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useWrite } from "@/ui/useWrite";

/** Şifre değişince öteki cihazların oturumu kapanır, bu telefonunki açık kalır. */
export default function ChangePassword() {
    const t = useTranslations("profile.password");
    const { busy, error, setError, save } = useWrite();
    const [current, setCurrent] = useState("");
    const [password, setPassword] = useState("");
    const [again, setAgain] = useState("");

    const submit = () => {
        if (password !== again) return setError(t("mismatch"));
        void save({
            name: "password",
            send: () => request("PUT", "/profile/password", { body: { current_password: current, password, password_confirmation: again } }),
            done: t("changed"),
            failed: t("changeFailed"),
        }, () => {
            router.back();
            notify(t("changed"));
        });
    };

    return (
        <FormScreen title={t("title")}>
            <Field label={t("current")} value={current} onChangeText={setCurrent} secureTextEntry autoComplete="current-password" textContentType="password" />
            <Field label={t("new")} hint={t("newHint")} value={password} onChangeText={setPassword} secureTextEntry autoComplete="new-password" textContentType="newPassword" />
            <Field label={t("confirm")} value={again} onChangeText={setAgain} secureTextEntry autoComplete="new-password" textContentType="newPassword" />
            <Text size="small" tone="ink3">{t("note")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy ? t("changing") : t("submit")} busy={busy !== null} disabled={current === "" || password === "" || again === ""} onPress={submit} />
        </FormScreen>
    );
}
