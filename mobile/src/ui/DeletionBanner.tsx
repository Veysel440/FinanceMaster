import { useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import { useFormat } from "@/i18n/Preferences";
import { Button, Notice, Text, useErrorText } from "./index";

/** Hesap silinmek üzere işaretlendiyse tarihini söyler ve vazgeçme düğmesini gösterir. */
export function DeletionBanner() {
    const t = useTranslations("dataRights.banner");
    const client = useQueryClient();
    const errorText = useErrorText();
    const { user } = useAuth();
    const { time } = useFormat();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    if (!user?.deletion_scheduled_for) return null;

    const cancel = async () => {
        setBusy(true);
        setError(null);
        try {
            await request("DELETE", "/profile/deletion");
            client.setQueryData(ME_KEY, { ...user, deletion_scheduled_for: null });
        } catch (e) {
            setError(errorText(e, t("cancelFailed")));
        } finally {
            setBusy(false);
        }
    };

    return (
        <View style={{ gap: 12 }}>
            <Notice>
                <Text font="strong">{t("title")}</Text> {t("body", { date: time(user.deletion_scheduled_for) })}
            </Notice>
            {error !== null && <Notice>{error}</Notice>}
            <Button variant="quiet" label={busy ? t("cancelling") : t("cancel")} busy={busy} onPress={() => void cancel()} />
        </View>
    );
}
