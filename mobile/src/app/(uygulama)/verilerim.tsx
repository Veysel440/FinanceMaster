import { useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import { Button, Field, LinkButton, Notice, Sheet, Text, useErrorText } from "@/ui";
import { DeletionBanner } from "@/ui/DeletionBanner";
import { Page } from "@/ui/Page";
import { saveFile } from "@/ui/saveFile";

/** Bütün verinin kopyasını almak ve hesabı silmek. İkisi de mevcut şifreyi ister. */
export default function MyData() {
    const t = useTranslations("dataRights");
    const { user } = useAuth();
    if (user === null) return null;
    return (
        <Page back title={t("title")}>
            <DeletionBanner />
            <ExportData />
            {!user.deletion_scheduled_for && <DeleteAccount />}
        </Page>
    );
}

function Password({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    const t = useTranslations("dataRights");
    return <Field label={t("password")} value={value} onChangeText={onChange} secureTextEntry autoComplete="current-password" textContentType="password" />;
}

function ExportData() {
    const t = useTranslations("dataRights.export");
    const tMobile = useTranslations("mobile.data");
    const errorText = useErrorText();
    const [password, setPassword] = useState("");
    // İndirildi ama henüz bir klasöre yazılmadı. Sunucu saatte 3 indirmeye izin verir: vazgeçince yeniden istenmez.
    const [file, setFile] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);

    const save = async (text: string) => {
        // iOS aynı adlı dosyanın üstüne yazmaz: ada saat de girer.
        const name = `financemaster-${new Date().toISOString().slice(0, 19).replace(/\D/g, "-")}.json`;
        const done = await saveFile(name, text);
        setFile(done ? null : text);
        setSaved(done);
    };
    const run = async (action: () => Promise<void>, failed: string) => {
        setBusy(true);
        setError(null);
        setSaved(false);
        try {
            await action();
        } catch (e) {
            setError(errorText(e, failed));
        } finally {
            setBusy(false);
        }
    };
    const download = () =>
        run(async () => {
            const text = await request<string>("POST", "/profile/export", { body: { password }, file: true }).finally(() => setPassword(""));
            setFile(text);
            await save(text).catch(() => setError(tMobile("saveFailed")));
        }, t("failed"));

    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 16 }}>
                <Text tone="ink2">{t("intro")}</Text>
                {error !== null && <Notice>{error}</Notice>}
                {saved && <Notice tone="accent">{tMobile("saved")}</Notice>}
                {file === null ? (
                    <>
                        <Password value={password} onChange={setPassword} />
                        <Button variant="quiet" label={busy ? t("preparing") : t("submit")} busy={busy} disabled={password === ""} onPress={() => void download()} />
                    </>
                ) : (
                    <>
                        <Text>{tMobile("pickFolder")}</Text>
                        <Button label={tMobile("save")} busy={busy} onPress={() => void run(() => save(file), tMobile("saveFailed"))} />
                    </>
                )}
            </View>
        </Sheet>
    );
}

function DeleteAccount() {
    const t = useTranslations("dataRights");
    const client = useQueryClient();
    const errorText = useErrorText();
    const { user, logout } = useAuth();
    const [open, setOpen] = useState(false);
    const [password, setPassword] = useState("");
    const [code, setCode] = useState("");
    const [email, setEmail] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    if (user === null) return null;

    const submit = async () => {
        if (email.trim().toLowerCase() !== user.email.toLowerCase()) return setError(t("delete.confirmMismatch"));
        setBusy(true);
        setError(null);
        try {
            const { data } = await request<{ data: { deleted: boolean; deletion_scheduled_for: string | null } }>("POST", "/profile/deletion", {
                body: user.two_factor_enabled ? { password, code: code.trim() } : { password },
            });
            // Bekleme süresi olmayan sunucuda hesap hemen silinir.
            if (data.deleted) return await logout();
            client.setQueryData(ME_KEY, { ...user, deletion_scheduled_for: data.deletion_scheduled_for });
        } catch (e) {
            setError(errorText(e, t("delete.failed")));
            setPassword("");
            setCode("");
            setBusy(false);
        }
    };

    return (
        <Sheet title={t("delete.title")}>
            <View style={{ padding: 16, gap: 16 }}>
                <Text tone="ink2">{t("delete.intro")}</Text>
                {!open ? (
                    <Button variant="danger" label={t("delete.start")} onPress={() => setOpen(true)} />
                ) : (
                    <>
                        <Text>{t("delete.what")}</Text>
                        <Text>{t("delete.grace")}</Text>
                        <Text tone="ink2">{t("delete.exportFirst")}</Text>
                        {error !== null && <Notice>{error}</Notice>}
                        <Password value={password} onChange={setPassword} />
                        {user.two_factor_enabled && <Field label={t("delete.code")} value={code} onChangeText={setCode} autoCapitalize="none" autoCorrect={false} autoComplete="one-time-code" maxLength={32} />}
                        <Field label={t.markup("delete.confirmLabel", { email: user.email, b: (text) => text })} value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} autoComplete="off" keyboardType="email-address" />
                        <Button
                            variant="danger"
                            label={busy ? t("delete.submitting") : t("delete.submit")}
                            busy={busy}
                            disabled={password === "" || email.trim() === "" || (user.two_factor_enabled && code.trim() === "")}
                            onPress={() => void submit()}
                        />
                        <LinkButton label={t("cancel")} onPress={() => setOpen(false)} />
                    </>
                )}
            </View>
        </Sheet>
    );
}
