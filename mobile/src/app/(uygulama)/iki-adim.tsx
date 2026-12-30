import { useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import { useColors } from "@/theme";
import { Button, Field, LinkButton, Notice, Text } from "@/ui";
import { notify } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { saveFile } from "@/ui/saveFile";
import { useWrite } from "@/ui/useWrite";

type Setup = { secret: string; otpauth_url: string };
type Codes = { data: { recovery_codes: string[] } };

/** İki adımlı doğrulama: açma, kurtarma kodlarını yenileme, kapatma. Anahtar da kodlar da yalnızca bir kez gösterilir. */
export default function TwoFactor() {
    const t = useTranslations("profile.twoFactor");
    const client = useQueryClient();
    const { user } = useAuth();
    const [setup, setSetup] = useState<Setup | null>(null);
    const [codes, setCodes] = useState<string[] | null>(null);
    if (user === null) return null;
    const show = async (next: string[]) => {
        setCodes(next);
        await client.invalidateQueries({ queryKey: ME_KEY });
    };
    return (
        <FormScreen title={t(codes === null ? "title" : "codes.title")}>
            {codes !== null ? <RecoveryCodes codes={codes} email={user.email} />
                : user.two_factor_enabled ? <Manage left={user.security.recovery_codes_left} total={user.security.recovery_codes_total} onCodes={show} />
                    : setup !== null ? <Confirm setup={setup} onCodes={show} onCancel={() => setSetup(null)} />
                        : <Begin onSetup={setSetup} />}
        </FormScreen>
    );
}

function Password({ hint, value, onChange }: { hint?: string; value: string; onChange: (value: string) => void }) {
    const t = useTranslations("profile.twoFactor");
    return <Field label={hint ? `${t("password")} ${hint}` : t("password")} value={value} onChangeText={onChange} secureTextEntry autoComplete="current-password" textContentType="password" />;
}

function Begin({ onSetup }: { onSetup: (setup: Setup) => void }) {
    const t = useTranslations("profile.twoFactor");
    const { busy, act } = useWrite();
    const [password, setPassword] = useState("");
    const send = async () => onSetup((await request<{ data: Setup }>("POST", "/profile/two-factor", { body: { password } })).data);
    return (
        <>
            <Text tone="ink2">{t("offIntro")}</Text>
            <Password hint={t("passwordHint")} value={password} onChange={setPassword} />
            <Button label={busy ? t("working") : t("enable")} busy={busy !== null} disabled={password === ""} onPress={() => void act({ name: "begin", send, done: t("scan.step2"), failed: t("failed") })} />
        </>
    );
}

function Confirm({ setup, onCodes, onCancel }: { setup: Setup; onCodes: (codes: string[]) => Promise<void>; onCancel: () => void }) {
    const t = useTranslations("profile.twoFactor");
    const tWeb = useTranslations("web.profile");
    const tMobile = useTranslations("mobile.account");
    const { busy, act } = useWrite();
    const [code, setCode] = useState("");
    const send = async () => onCodes((await request<Codes>("POST", "/profile/two-factor/confirm", { body: { code: code.trim() } })).data.recovery_codes);
    return (
        <>
            <Text tone="ink2">{tWeb("setupManual")}</Text>
            <View style={{ gap: 4 }}>
                <Text size="small" tone="ink3">{tWeb("setupKey")}</Text>
                {/* Boşluklar okumak içindir; doğrulayıcı uygulamalar kopyalanan anahtardaki boşluğu yok sayar. */}
                <Text selectable size="title" font="strong">{setup.secret.match(/.{1,4}/g)?.join(" ")}</Text>
            </View>
            <Button variant="quiet" label={tMobile("openApp")} onPress={() => void Linking.openURL(setup.otpauth_url).catch(() => notify(tMobile("noApp")))} />
            <Text tone="ink2">{t("scan.step2")}</Text>
            <Field label={t("scan.code")} value={code} onChangeText={setCode} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={16} />
            <Button label={busy ? t("working") : t("scan.confirm")} busy={busy !== null} disabled={code.trim() === ""} onPress={() => void act({ name: "confirm", send, done: t("enabled"), failed: t("failed") })} />
            <LinkButton label={t("cancel")} onPress={onCancel} />
        </>
    );
}

function Manage({ left, total, onCodes }: { left: number | null; total: number; onCodes: (codes: string[]) => Promise<void> }) {
    const t = useTranslations("profile.twoFactor");
    const tWeb = useTranslations("web.profile");
    const client = useQueryClient();
    const { busy, error, act, save } = useWrite();
    const [password, setPassword] = useState("");
    const [code, setCode] = useState("");
    const [closing, setClosing] = useState(false);
    const renew = async () => onCodes((await request<Codes>("POST", "/profile/two-factor/recovery-codes", { body: { password } })).data.recovery_codes);
    const disable = async () => {
        await request("DELETE", "/profile/two-factor", { body: { password, code: code.trim() } });
        await client.invalidateQueries({ queryKey: ME_KEY });
    };
    return (
        <>
            <Text tone="ink2">{t(closing ? "disableIntro" : "onIntro")}</Text>
            {!closing && <Text size="small" tone="ink3">{tWeb("codesLeft", { count: left ?? 0, total })}</Text>}
            <Password value={password} onChange={setPassword} />
            {closing ? (
                <>
                    <Field label={t("disableCode")} value={code} onChangeText={setCode} autoCapitalize="none" autoCorrect={false} autoComplete="one-time-code" maxLength={32} />
                    {error !== null && <Notice>{error}</Notice>}
                    <Button variant="danger" label={busy ? t("working") : t("disableConfirm")} busy={busy !== null} disabled={password === "" || code.trim() === ""} onPress={() => void save({ name: "disable", send: disable, done: t("disabled"), failed: t("failed") })} />
                    <LinkButton label={t("cancel")} onPress={() => setClosing(false)} />
                </>
            ) : (
                <>
                    <Button variant="quiet" label={busy ? t("working") : t("regenerate")} busy={busy !== null} disabled={password === ""} onPress={() => void act({ name: "renew", send: renew, done: t("regenerated"), failed: t("failed") })} />
                    <Button variant="danger" label={t("disable")} disabled={busy !== null} onPress={() => setClosing(true)} />
                </>
            )}
        </>
    );
}

function RecoveryCodes({ codes, email }: { codes: string[]; email: string }) {
    const t = useTranslations("profile.twoFactor.codes");
    const tWeb = useTranslations("web.profile");
    const tMobile = useTranslations("mobile");
    const colors = useColors();
    const [saved, setSaved] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const download = async () => {
        setError(null);
        // iOS aynı adlı dosyanın üstüne yazmaz: ada saat de girer.
        const name = `financemaster-kurtarma-kodlari-${new Date().toISOString().slice(0, 19).replace(/\D/g, "-")}.txt`;
        try {
            if (await saveFile(name, `${t("fileHeader", { email })}\n\n${codes.join("\n")}\n`, "text/plain")) setSaved(true);
        } catch {
            setError(tMobile("data.saveFailed"));
        }
    };
    return (
        <>
            <Text tone="ink2">{t("intro")}</Text>
            <View style={{ padding: 16, borderWidth: 1, borderColor: colors.accent, borderRadius: 4, backgroundColor: colors.accentWash }}>
                <Text selectable size="title" font="strong" style={{ lineHeight: 30 }}>{codes.join("\n")}</Text>
            </View>
            <Text size="small" tone="ink3">{tWeb("codesOnce")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            {saved && <Notice tone="accent">{tMobile("account.codesSaved")}</Notice>}
            <Button variant="quiet" label={tMobile("account.saveCodes")} onPress={() => void download()} />
            <Button label={t("done")} onPress={() => router.back()} />
        </>
    );
}
